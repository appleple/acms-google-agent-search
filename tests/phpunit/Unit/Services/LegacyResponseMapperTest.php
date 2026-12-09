<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\LegacyResponseMapper;
use Acms\Plugins\GoogleAgentSearch\Services\SearchQuery;
use Acms\Plugins\GoogleAgentSearch\Services\SearchResult;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * @phpstan-import-type SearchVars from SearchResult
 * @phpstan-import-type SearchItem from SearchResult
 * @phpstan-import-type SearchQueries from SearchResult
 */
final class LegacyResponseMapperTest extends TestCase
{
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
     * @param array<string, mixed> $derived
     * @return array<string, mixed>
     */
    private function searchResult(array $derived): array
    {
        return ['id' => 'x', 'document' => ['derivedStructData' => $derived]];
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, string> $overrides
     * @return SearchVars
     */
    private function map(array $response, int $start = 1, array $overrides = []): array
    {
        return (new LegacyResponseMapper())->map($response, new SearchQuery('cms', $start, 'u'), $this->settings($overrides));
    }

    /**
     * @param SearchVars $vars
     * @return list<SearchItem>
     */
    private function items(array $vars): array
    {
        if (!isset($vars['items'])) {
            $this->fail('items がありません');
        }

        return $vars['items'];
    }

    /**
     * @param SearchVars $vars
     * @return SearchQueries
     */
    private function queries(array $vars): array
    {
        if (!isset($vars['queries'])) {
            $this->fail('queries がありません');
        }

        return $vars['queries'];
    }

    /**
     * @param SearchVars $vars
     * @return list<array{page: int, startIndex: int, isCurrent: bool}>
     */
    private function pages(array $vars): array
    {
        if (!isset($vars['pager'])) {
            $this->fail('pager がありません');
        }

        return $vars['pager']['pages'];
    }

    #[Test]
    public function 検索結果を旧_CSE_の_items_と同じ変数名にする(): void
    {
        $vars = $this->map([
            'results' => [
                $this->searchResult([
                    'title' => 'a-blog cms とは',
                    'htmlTitle' => 'a-blog <b>cms</b> とは',
                    'link' => 'https://example.com/about.html',
                    'displayLink' => 'example.com',
                    'formattedUrl' => 'https://example.com/about.html',
                    'htmlFormattedUrl' => 'https://example.com/about.html',
                    'snippets' => [
                        ['snippet' => '国産 <b>CMS</b> です', 'snippet_status' => 'SUCCESS'],
                    ],
                    'pagemap' => ['metatags' => [['og:image' => 'https://example.com/ogp.png']]],
                ]),
            ],
            'totalSize' => 1,
        ]);

        $this->assertSame('success', $vars['searchStatus']);
        $this->assertSame('cms', $vars['keyword']);
        $this->assertSame([
            [
                'index' => 1,
                'title' => 'a-blog cms とは',
                'htmlTitle' => 'a-blog <b>cms</b> とは',
                'link' => 'https://example.com/about.html',
                'displayLink' => 'example.com',
                'formattedUrl' => 'https://example.com/about.html',
                'htmlFormattedUrl' => 'https://example.com/about.html',
                'snippet' => '国産 CMS です',
                'htmlSnippet' => '国産 <b>CMS</b> です',
                'image' => 'https://example.com/ogp.png',
                'pagemap' => ['metatags' => [['og:image' => 'https://example.com/ogp.png']]],
            ],
        ], $this->items($vars));
        $this->assertSame(['totalResults' => '1', 'formattedTotalResults' => '1'], $vars['searchInformation'] ?? null);
    }

    #[Test]
    public function 欠けている項目はリンクなどから補う(): void
    {
        $vars = $this->map([
            'results' => [
                $this->searchResult([
                    'title' => 'A & B',
                    'link' => 'https://www.example.com/a',
                ]),
            ],
            'totalSize' => 1,
        ]);

        $item = $this->items($vars)[0];
        $this->assertSame('A &amp; B', $item['htmlTitle']);
        $this->assertSame('www.example.com', $item['displayLink']);
        $this->assertSame('https://www.example.com/a', $item['formattedUrl']);
        $this->assertSame('', $item['snippet']);
        $this->assertSame('', $item['image']);
        $this->assertArrayNotHasKey('pagemap', $item);
    }

    #[Test]
    public function スニペットが無い状態のものは使わない(): void
    {
        $vars = $this->map([
            'results' => [
                $this->searchResult([
                    'link' => 'https://example.com/a',
                    'snippets' => [
                        ['snippet' => 'No snippet is available for this page.', 'snippet_status' => 'NO_SNIPPET_AVAILABLE'],
                    ],
                ]),
            ],
        ]);

        $this->assertSame('', $this->items($vars)[0]['snippet']);
    }

    #[Test]
    public function リンクの無い結果と_http_以外の画像は出さない(): void
    {
        $vars = $this->map([
            'results' => [
                $this->searchResult(['title' => 'no link']),
                $this->searchResult([
                    'link' => 'https://example.com/a',
                    'pagemap' => ['metatags' => [['og:image' => 'javascript:alert(1)']]],
                ]),
            ],
        ]);

        $this->assertCount(1, $this->items($vars));
        $this->assertSame('', $this->items($vars)[0]['image']);
    }

    #[Test]
    public function og_image_が無ければ_cse_image_を画像にする(): void
    {
        $vars = $this->map([
            'results' => [
                $this->searchResult([
                    'link' => 'https://example.com/a',
                    'pagemap' => ['cse_image' => [['src' => 'https://example.com/c.jpg']]],
                ]),
            ],
        ]);

        $this->assertSame('https://example.com/c.jpg', $this->items($vars)[0]['image']);
    }

    #[Test]
    public function 結果が0件なら_empty_にして_items_を出さない(): void
    {
        $vars = $this->map(['totalSize' => 0]);

        $this->assertSame('empty', $vars['searchStatus']);
        $this->assertArrayNotHasKey('items', $vars);
        $this->assertSame(['searchTerms' => 'cms'], $vars['notFound'] ?? null);
    }

    #[Test]
    public function 次のページがあれば_nextPage_に次の_startIndex_を出す(): void
    {
        $vars = $this->map([
            'results' => array_fill(0, 10, $this->searchResult(['link' => 'https://example.com/'])),
            'totalSize' => 35,
            'nextPageToken' => 'token',
        ], 11);

        $this->assertSame(
            [['searchTerms' => 'cms', 'startIndex' => 11, 'count' => 10, 'totalResults' => '35']],
            $this->queries($vars)['request']
        );
        $this->assertSame([['startIndex' => 1, 'count' => 10]], $this->queries($vars)['previousPage'] ?? null);
        $this->assertSame([['startIndex' => 21, 'count' => 10]], $this->queries($vars)['nextPage'] ?? null);
        $this->assertSame(11, $this->items($vars)[0]['index']);
    }

    #[Test]
    public function 最初のページには_previousPage_を_最後のページには_nextPage_を出さない(): void
    {
        $first = $this->map([
            'results' => [$this->searchResult(['link' => 'https://example.com/'])],
            'totalSize' => 1,
        ]);

        $this->assertArrayNotHasKey('previousPage', $this->queries($first));
        $this->assertArrayNotHasKey('nextPage', $this->queries($first));
    }

    #[Test]
    public function 最大ページ数を超える_nextPage_は出さない(): void
    {
        $vars = $this->map([
            'results' => array_fill(0, 10, $this->searchResult(['link' => 'https://example.com/'])),
            'totalSize' => 500,
            'nextPageToken' => 'token',
        ], 21, ['google_agent_search_max_pages' => '3']);

        $this->assertArrayNotHasKey('nextPage', $this->queries($vars));
    }

    #[Test]
    public function ページ番号の一覧を現在のページの印を付けて出す(): void
    {
        $vars = $this->map([
            'results' => array_fill(0, 10, $this->searchResult(['link' => 'https://example.com/'])),
            'totalSize' => 25,
            'nextPageToken' => 'token',
        ], 11);

        $this->assertSame([
            ['page' => 1, 'startIndex' => 1, 'isCurrent' => false],
            ['page' => 2, 'startIndex' => 11, 'isCurrent' => true],
            ['page' => 3, 'startIndex' => 21, 'isCurrent' => false],
        ], $this->pages($vars));
    }

    #[Test]
    public function 次のページが無ければ推定件数が多くても現在のページまでしか出さない(): void
    {
        $vars = $this->map([
            'results' => array_fill(0, 10, $this->searchResult(['link' => 'https://example.com/'])),
            'totalSize' => 1000,
        ], 11);

        $this->assertCount(2, $this->pages($vars));
    }

    #[Test]
    public function ページ番号は最大ページ数で打ち切る(): void
    {
        $vars = $this->map([
            'results' => array_fill(0, 10, $this->searchResult(['link' => 'https://example.com/'])),
            'totalSize' => 1000,
            'nextPageToken' => 'token',
        ], 1, ['google_agent_search_max_pages' => '5']);

        $this->assertCount(5, $this->pages($vars));
    }

    #[Test]
    public function スペル訂正があれば_spelling_を出す(): void
    {
        $vars = $this->map([
            'results' => [$this->searchResult(['link' => 'https://example.com/'])],
            'correctedQuery' => 'a-blog <cms>',
        ]);

        $this->assertSame(
            ['correctedQuery' => 'a-blog <cms>', 'htmlCorrectedQuery' => 'a-blog &lt;cms&gt;', 'isApplied' => true],
            $vars['spelling'] ?? null
        );
    }

    #[Test]
    public function スペル訂正を無効にしていれば_spelling_を出さない(): void
    {
        $vars = $this->map([
            'results' => [$this->searchResult(['link' => 'https://example.com/'])],
            'correctedQuery' => 'corrected',
        ], 1, ['google_agent_search_spell_correction' => 'off']);

        $this->assertArrayNotHasKey('spelling', $vars);
    }

    #[Test]
    public function 提案のみのスペル訂正は適用済みにしない(): void
    {
        $vars = $this->map([
            'results' => [$this->searchResult(['link' => 'https://example.com/'])],
            'correctedQuery' => 'corrected',
        ], 1, ['google_agent_search_spell_correction' => 'suggestion']);

        $this->assertFalse($vars['spelling']['isApplied'] ?? null);
    }
}
