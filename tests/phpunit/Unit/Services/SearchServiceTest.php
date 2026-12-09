<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\SearchException;
use Acms\Plugins\GoogleAgentSearch\Services\SearchQuery;
use Acms\Plugins\GoogleAgentSearch\Services\SearchService;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\Plugins\GoogleAgentSearch\Tests\Unit\Doubles\ArrayResultCache;
use Acms\Plugins\GoogleAgentSearch\Tests\Unit\Doubles\FakeSearchDriver;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class SearchServiceTest extends TestCase
{
    private int $now = 1_000_000;

    /**
     * @param array<string, string> $overrides
     */
    private function settings(array $overrides = []): Settings
    {
        $values = $overrides + [
            'google_agent_search_project_id' => 'p',
            'google_agent_search_engine_id' => 'e',
            'google_agent_search_api_key' => 'k',
        ];

        return Settings::fromConfig(static fn (string $key): string => $values[$key] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return [
            'results' => [
                ['document' => ['derivedStructData' => ['title' => 't', 'link' => 'https://example.com/']]],
            ],
            'totalSize' => 1,
        ];
    }

    private function service(FakeSearchDriver $driver, ?ArrayResultCache $cache = null): SearchService
    {
        return new SearchService($driver, $cache ?? new ArrayResultCache(), fn (): int => $this->now);
    }

    #[Test]
    public function キーワードが空なら検索せずに_idle_を返す(): void
    {
        $driver = new FakeSearchDriver($this->response());

        $result = $this->service($driver)->search($this->settings(), new SearchQuery(" \u{3000} ", 1, 'u'));

        $this->assertSame([], $driver->bodies);
        $this->assertSame(['keyword' => '', 'searchStatus' => 'idle'], $result->vars());
        $this->assertNull($result->exception());
    }

    #[Test]
    public function 設定が足りなければ検索せずに設定エラーを返す(): void
    {
        $driver = new FakeSearchDriver($this->response());

        $result = $this->service($driver)->search(
            $this->settings(['google_agent_search_api_key' => '']),
            new SearchQuery('cms', 1, 'u')
        );

        $this->assertSame([], $driver->bodies);
        $this->assertSame('error', $result->vars()['searchStatus']);
        $this->assertSame(['code' => SearchException::CONFIG_ERROR], $result->vars()['error'] ?? null);
        $this->assertSame(SearchException::CONFIG_ERROR, $result->exception()?->errorCode());
        $this->assertSame(['api_key'], $result->exception()->context()['problems'] ?? null);
    }

    #[Test]
    public function 検索してテンプレート用の変数にする(): void
    {
        $driver = new FakeSearchDriver($this->response());

        $result = $this->service($driver)->search($this->settings(), new SearchQuery('cms', 1, 'u'));

        $this->assertSame('cms', $driver->bodies[0]['query']);
        $this->assertSame('success', $result->vars()['searchStatus']);
        $this->assertSame('https://example.com/', $result->vars()['items'][0]['link'] ?? null);
        $this->assertFalse($result->isFromCache());
    }

    #[Test]
    public function 失敗したらエラーコードを変数に入れて例外を返す(): void
    {
        $driver = new FakeSearchDriver([], new SearchException(SearchException::FAILED_PRECONDITION, 'failed'));

        $result = $this->service($driver)->search($this->settings(), new SearchQuery('cms', 1, 'u'));

        $this->assertSame(
            ['keyword' => 'cms', 'searchStatus' => 'error', 'error' => ['code' => SearchException::FAILED_PRECONDITION]],
            $result->vars()
        );
        $this->assertSame(SearchException::FAILED_PRECONDITION, $result->exception()?->errorCode());
    }

    #[Test]
    public function キャッシュの秒数が0なら保存しない(): void
    {
        $cache = new ArrayResultCache();

        $this->service(new FakeSearchDriver($this->response()), $cache)
            ->search($this->settings(), new SearchQuery('cms', 1, 'u'));

        $this->assertSame([], $cache->items);
    }

    #[Test]
    public function キャッシュの有効期間内は同じ検索で_Google_を呼ばない(): void
    {
        $cache = new ArrayResultCache();
        $settings = $this->settings(['google_agent_search_cache_ttl' => '60']);
        $driver = new FakeSearchDriver($this->response());

        $this->service($driver, $cache)->search($settings, new SearchQuery('cms', 1, 'user-a'));
        $this->now += 59;
        $second = $this->service($driver, $cache)->search($settings, new SearchQuery('cms', 1, 'user-b'));

        $this->assertCount(1, $driver->bodies);
        $this->assertTrue($second->isFromCache());
        $this->assertSame('https://example.com/', $second->vars()['items'][0]['link'] ?? null);
    }

    #[Test]
    public function キャッシュの有効期間を過ぎたら呼び直す(): void
    {
        $cache = new ArrayResultCache();
        $settings = $this->settings(['google_agent_search_cache_ttl' => '60']);
        $driver = new FakeSearchDriver($this->response());

        $this->service($driver, $cache)->search($settings, new SearchQuery('cms', 1, 'u'));
        $this->now += 61;
        $this->service($driver, $cache)->search($settings, new SearchQuery('cms', 1, 'u'));

        $this->assertCount(2, $driver->bodies);
    }

    #[Test]
    public function ページが違えば別のキャッシュにする(): void
    {
        $cache = new ArrayResultCache();
        $settings = $this->settings(['google_agent_search_cache_ttl' => '60']);
        $driver = new FakeSearchDriver($this->response());

        $this->service($driver, $cache)->search($settings, new SearchQuery('cms', 1, 'u'));
        $this->service($driver, $cache)->search($settings, new SearchQuery('cms', 11, 'u'));

        $this->assertCount(2, $driver->bodies);
    }

    #[Test]
    public function 上限超過のときは期限切れのキャッシュを返す(): void
    {
        $cache = new ArrayResultCache();
        $settings = $this->settings(['google_agent_search_cache_ttl' => '60']);

        $this->service(new FakeSearchDriver($this->response()), $cache)
            ->search($settings, new SearchQuery('cms', 1, 'u'));
        $this->now += 600;
        $result = $this->service(
            new FakeSearchDriver([], new SearchException(SearchException::QUOTA_EXCEEDED, 'quota')),
            $cache
        )->search($settings, new SearchQuery('cms', 1, 'u'));

        $this->assertSame('success', $result->vars()['searchStatus']);
        $this->assertTrue($result->vars()['isStale'] ?? false);
        $this->assertTrue($result->isFromCache());
        $this->assertSame(SearchException::QUOTA_EXCEEDED, $result->exception()?->errorCode());
    }

    #[Test]
    public function 上限超過以外の失敗では期限切れのキャッシュを使わない(): void
    {
        $cache = new ArrayResultCache();
        $settings = $this->settings(['google_agent_search_cache_ttl' => '60']);

        $this->service(new FakeSearchDriver($this->response()), $cache)
            ->search($settings, new SearchQuery('cms', 1, 'u'));
        $this->now += 600;
        $result = $this->service(
            new FakeSearchDriver([], new SearchException(SearchException::HTTP_ERROR, '503')),
            $cache
        )->search($settings, new SearchQuery('cms', 1, 'u'));

        $this->assertSame('error', $result->vars()['searchStatus']);
    }

    #[Test]
    public function 期限切れのキャッシュは有効期間に猶予を足して保存する(): void
    {
        $cache = new ArrayResultCache();

        $this->service(new FakeSearchDriver($this->response()), $cache)
            ->search($this->settings(['google_agent_search_cache_ttl' => '60']), new SearchQuery('cms', 1, 'u'));

        $this->assertSame(60 + SearchService::STALE_GRACE_SECONDS, array_values($cache->items)[0]['lifetime']);
    }
}
