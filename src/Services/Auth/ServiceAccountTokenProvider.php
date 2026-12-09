<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Auth;

use Acms\Plugins\GoogleAgentSearch\Services\Cache\ResultCache;
use Acms\Plugins\GoogleAgentSearch\Services\SearchException;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Closure;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Throwable;

/**
 * サービスアカウントの鍵（JSON ファイル）からアクセストークンを取得し、期限の少し前までキャッシュする。
 * トークンの取得は a-blog cms 本体に同梱の google/auth に任せる。
 */
final class ServiceAccountTokenProvider implements AccessTokenProvider
{
    public const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    /** 期限切れの直前に使わないよう、この秒数だけ早めに取り直す */
    private const EXPIRY_MARGIN_SECONDS = 300;

    /**
     * @param string $publicRoot 公開ディレクトリ（ドキュメントルート）。この中に置かれた鍵は使わない
     * @param Closure(): int $now
     * @param (Closure(array<string, mixed>): array<string, mixed>)|null $fetcher 鍵の内容からトークンの応答を返す（テスト用）
     */
    public function __construct(
        private readonly ResultCache $cache,
        private readonly string $publicRoot,
        private readonly Closure $now,
        private readonly ?Closure $fetcher = null
    ) {
    }

    public function token(Settings $settings): string
    {
        $key = $this->readKey($settings->serviceAccountPath);
        $cacheKey = 'google_agent_search_token_' . hash('sha256', $settings->serviceAccountPath . "\n" . $key['client_email']);
        $now = ($this->now)();

        $cached = $this->cache->get($cacheKey);
        if (
            $cached !== null
            && is_string($cached['token'] ?? null)
            && is_int($cached['expiresAt'] ?? null)
            && $cached['expiresAt'] > $now
        ) {
            return $cached['token'];
        }

        $response = $this->fetch($key);
        $token = $response['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new SearchException(SearchException::AUTH_ERROR, 'アクセストークンを取得できませんでした');
        }
        $expiresIn = is_int($response['expires_in'] ?? null) ? $response['expires_in'] : 3600;
        $lifetime = $expiresIn - self::EXPIRY_MARGIN_SECONDS;
        if ($lifetime > 0) {
            $this->cache->put($cacheKey, ['token' => $token, 'expiresAt' => $now + $lifetime], $lifetime);
        }

        return $token;
    }

    /**
     * @return array<string, mixed>&array{client_email: string}
     */
    private function readKey(string $path): array
    {
        $realPath = realpath($path);
        if ($realPath === false || !is_file($realPath) || !is_readable($realPath)) {
            throw new SearchException(SearchException::CONFIG_ERROR, 'サービスアカウントの鍵を読めません', 0, '', ['problems' => ['service_account_path']]);
        }
        $publicRoot = realpath($this->publicRoot);
        if ($publicRoot !== false && str_starts_with($realPath, rtrim($publicRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            throw new SearchException(SearchException::CONFIG_ERROR, 'サービスアカウントの鍵が公開ディレクトリの中にあります', 0, '', ['problems' => ['service_account_path']]);
        }
        $key = json_decode((string) file_get_contents($realPath), true);
        if (
            !is_array($key)
            || ($key['type'] ?? null) !== 'service_account'
            || !is_string($key['client_email'] ?? null)
            || !is_string($key['private_key'] ?? null)
        ) {
            throw new SearchException(SearchException::CONFIG_ERROR, 'サービスアカウントの鍵の形式が正しくありません', 0, '', ['problems' => ['service_account_path']]);
        }
        /** @var array<string, mixed>&array{client_email: string} $key */
        return $key;
    }

    /**
     * @param array<string, mixed> $key
     * @return array<string, mixed>
     */
    private function fetch(array $key): array
    {
        if ($this->fetcher !== null) {
            return ($this->fetcher)($key);
        }
        if (!class_exists(ServiceAccountCredentials::class)) {
            throw new SearchException(SearchException::CONFIG_ERROR, 'google/auth が見つかりません');
        }
        try {
            $response = (new ServiceAccountCredentials(self::SCOPE, $key))->fetchAuthToken();
        } catch (Throwable $e) {
            // Why not $e をつなぐ: 例外に鍵の一部や応答が含まれることがあるため、種類だけを残す。
            throw new SearchException(SearchException::AUTH_ERROR, 'アクセストークンを取得できませんでした', 0, '', ['exception' => get_class($e)]);
        }

        /** @var array<string, mixed> $response */
        return $response;
    }
}
