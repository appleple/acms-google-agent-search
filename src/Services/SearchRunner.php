<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

use Acms\Plugins\GoogleAgentSearch\Services\Auth\ServiceAccountTokenProvider;
use Acms\Plugins\GoogleAgentSearch\Services\Cache\CoreResultCache;
use Acms\Plugins\GoogleAgentSearch\Services\Driver\LiteDriver;
use Acms\Plugins\GoogleAgentSearch\Services\Driver\SearchDriver;
use Acms\Plugins\GoogleAgentSearch\Services\Driver\StandardDriver;
use Acms\Plugins\GoogleAgentSearch\Services\Http\GuzzleHttpClient;
use Acms\Services\Facades\Cache;
use Acms\Services\Facades\Common;
use Throwable;

/**
 * GET / V2 モジュールから呼ぶ入口。a-blog cms のグローバル状態（コンフィグ・Cookie・ログ・キャッシュ）に
 * 触れる処理をここに閉じ、検索の本体（SearchService）は単体テストできるように保つ。
 *
 * @phpstan-import-type SearchVars from SearchResult
 */
final class SearchRunner
{
    /** 同じ種類の失敗のログを残す間隔（秒）。リクエストのたびに通知メールが送られないようにする */
    private const LOG_INTERVAL_SECONDS = 600;

    /**
     * @return SearchVars テンプレートに渡す変数
     */
    public static function run(int $blogId, ?int $moduleId, string $keyword, string $start): array
    {
        try {
            $settings = self::settings($blogId, $moduleId);
            $query = SearchQuery::fromInput($keyword, $start, self::pseudoId());
            $cache = new CoreResultCache();
            $now = static fn (): int => time();
            $service = new SearchService(self::driver($settings, $cache, $now), $cache, $now);
            $result = $service->search($settings, $query);
        } catch (Throwable $e) {
            \AcmsLogger::warning('GoogleAgentSearch: 検索の処理中に想定外のエラーが発生しました', Common::exceptionArray($e, ['bid' => $blogId]));

            return ['keyword' => $keyword, 'searchStatus' => 'error', 'error' => ['code' => 'unexpected_error']];
        }

        $exception = $result->exception();
        if ($exception !== null) {
            self::report($blogId, $exception);
        }

        return $result->vars();
    }

    /**
     * 接続先と認証情報はプラグインの設定ページ、表示の条件はモジュール ID の設定（モジュールの編集画面の「表示設定」）から読む。
     *
     * Why not config(): ブログにコンフィグセットが割り当てられていると、config() はコンフィグセットの値を返し、
     * 設定ページ（ブログのコンフィグ）に保存した値が読めないため。
     */
    public static function settings(int $blogId, ?int $moduleId = null): Settings
    {
        $config = \Config::loadDefaultField();
        $config->overload(\Config::loadBlogConfig($blogId));
        $moduleConfig = $moduleId !== null && $moduleId > 0
            ? \Config::loadModuleConfig($moduleId, defined('RID') ? RID : null)
            : null;
        $read = Settings::combineConfig(
            static fn (string $key): string => $config->get($key),
            static fn (string $key): string => $moduleConfig !== null ? $moduleConfig->get($key) : ''
        );

        $env = [];
        foreach ([Settings::ENV_API_KEY, Settings::ENV_SERVICE_ACCOUNT_PATH] as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $env[$name] = $value;
            } elseif (isset($_ENV[$name]) && is_string($_ENV[$name])) {
                $env[$name] = $_ENV[$name];
            }
        }

        return Settings::fromConfig($read, $env);
    }

    /**
     * @param \Closure(): int $now
     */
    private static function driver(Settings $settings, CoreResultCache $cache, \Closure $now): SearchDriver
    {
        $http = new GuzzleHttpClient();
        if ($settings->mode === Settings::MODE_STANDARD) {
            $publicRoot = defined('SCRIPT_DIR') ? SCRIPT_DIR : '';

            return new StandardDriver($http, new ServiceAccountTokenProvider($cache, $publicRoot, $now));
        }

        return new LiteDriver($http);
    }

    private static function pseudoId(): string
    {
        $sessionName = defined('SESSION_NAME') ? SESSION_NAME : (string) session_name();

        return (new PseudoIdResolver())->resolve($_COOKIE, $sessionName);
    }

    /**
     * 失敗を監査ログに残す。訪問者の検索で起こせる失敗（上限超過）は notice、設定や Google 側の問題は warning にする。
     */
    private static function report(int $blogId, SearchException $e): void
    {
        $throttleKey = 'google_agent_search_log_' . $blogId . '_' . $e->errorCode();
        try {
            if (Cache::temp()->has($throttleKey)) {
                return;
            }
            Cache::temp()->put($throttleKey, 1, self::LOG_INTERVAL_SECONDS);
        } catch (Throwable) {
            // キャッシュが使えないときは毎回記録する
        }

        $context = [
            'bid' => $blogId,
            'code' => $e->errorCode(),
            'httpStatus' => $e->httpStatus(),
            'googleMessage' => $e->googleMessage(),
        ] + $e->context();
        $message = 'GoogleAgentSearch: ' . $e->getMessage();

        if ($e->errorCode() === SearchException::QUOTA_EXCEEDED) {
            \AcmsLogger::notice($message, $context);
            return;
        }
        \AcmsLogger::warning($message, $context);
    }
}
