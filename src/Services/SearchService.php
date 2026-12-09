<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

use Acms\Plugins\GoogleAgentSearch\Services\Cache\ResultCache;
use Acms\Plugins\GoogleAgentSearch\Services\Driver\SearchDriver;
use Closure;

/**
 * 検索の流れをまとめる。設定の確認 → キャッシュ → Google への問い合わせ → テンプレート用の変数への変換。
 * 例外は外へ投げず、エラーコード付きの変数にして返す（テンプレートで「0件」と「失敗」を区別できるようにする）。
 */
final class SearchService
{
    /**
     * キャッシュは有効期間にこの秒数を足して保存し、上限超過のときだけ期限切れでも使う。
     */
    public const STALE_GRACE_SECONDS = 3600;

    private readonly RequestBodyBuilder $bodyBuilder;

    private readonly LegacyResponseMapper $mapper;

    /**
     * @param Closure(): int $now
     */
    public function __construct(
        private readonly SearchDriver $driver,
        private readonly ResultCache $cache,
        private readonly Closure $now
    ) {
        $this->bodyBuilder = new RequestBodyBuilder();
        $this->mapper = new LegacyResponseMapper();
    }

    public function search(Settings $settings, SearchQuery $query): SearchResult
    {
        if ($query->keyword === '') {
            return new SearchResult(['keyword' => '', 'searchStatus' => 'idle']);
        }

        $problems = $settings->problems();
        if ($problems !== []) {
            return $this->failure($query, new SearchException(
                SearchException::CONFIG_ERROR,
                'Google Agent Search の設定が足りません',
                0,
                '',
                ['problems' => $problems]
            ));
        }

        $body = $this->bodyBuilder->build($settings, $query);
        $cacheKey = $this->cacheKey($settings, $body);
        $cached = $settings->cacheTtl > 0 ? $this->cachedResponse($cacheKey) : null;
        $now = ($this->now)();

        if ($cached !== null && $now - $cached['fetchedAt'] <= $settings->cacheTtl) {
            return new SearchResult($this->mapper->map($cached['response'], $query, $settings), null, true);
        }

        try {
            $response = $this->driver->search($settings, $body);
        } catch (SearchException $e) {
            if ($cached !== null && $e->errorCode() === SearchException::QUOTA_EXCEEDED) {
                $vars = $this->mapper->map($cached['response'], $query, $settings);
                $vars['isStale'] = true;

                return new SearchResult($vars, $e, true);
            }

            return $this->failure($query, $e);
        }

        if ($settings->cacheTtl > 0) {
            $this->cache->put(
                $cacheKey,
                ['fetchedAt' => $now, 'response' => $response],
                $settings->cacheTtl + self::STALE_GRACE_SECONDS
            );
        }

        return new SearchResult($this->mapper->map($response, $query, $settings));
    }

    private function failure(SearchQuery $query, SearchException $e): SearchResult
    {
        return new SearchResult([
            'keyword' => $query->keyword,
            'searchStatus' => 'error',
            'error' => ['code' => $e->errorCode()],
        ], $e);
    }

    /**
     * userPseudoId は利用者ごとに変わるため、キャッシュのキーに含めない（同じ検索を共有する）。
     *
     * @param array<string, mixed> $body
     */
    private function cacheKey(Settings $settings, array $body): string
    {
        unset($body['userPseudoId']);

        return 'google_agent_search_result_' . hash('sha256', $settings->mode . "\n" . json_encode($body));
    }

    /**
     * @return array{fetchedAt: int, response: array<string, mixed>}|null
     */
    private function cachedResponse(string $key): ?array
    {
        $cached = $this->cache->get($key);
        if ($cached === null || !is_int($cached['fetchedAt'] ?? null) || !is_array($cached['response'] ?? null)) {
            return null;
        }
        /** @var array<string, mixed> $response */
        $response = $cached['response'];

        return ['fetchedAt' => $cached['fetchedAt'], 'response' => $response];
    }
}
