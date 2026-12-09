<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * Discovery Engine の応答を、旧 Custom Search JSON API（Json_2Tpl で使っていた形）と同じ変数名の配列にする。
 * 既存のテンプレートを、モジュール名の差し替えを中心に移行できるようにするため。
 *
 * @phpstan-import-type SearchVars from SearchResult
 * @phpstan-import-type SearchItem from SearchResult
 * @phpstan-import-type SearchQueries from SearchResult
 */
final class LegacyResponseMapper
{
    /** ページ番号の一覧に並べる最大の数 */
    private const PAGER_WINDOW = 10;

    /**
     * @param array<string, mixed> $response
     * @return SearchVars
     */
    public function map(array $response, SearchQuery $query, Settings $settings): array
    {
        $items = $this->items($response['results'] ?? [], $query->start);
        $totalSize = $this->totalSize($response['totalSize'] ?? null, $query, count($items));
        $hasNextToken = is_string($response['nextPageToken'] ?? null) && $response['nextPageToken'] !== '';

        $vars = [
            'keyword' => $query->keyword,
            'searchStatus' => $items === [] ? 'empty' : 'success',
            'searchInformation' => [
                'totalResults' => (string) $totalSize,
                'formattedTotalResults' => number_format($totalSize),
            ],
            'queries' => $this->queries($query, $settings, count($items), $totalSize, $hasNextToken),
        ];

        if ($items === []) {
            // Why not keyword: 標準テンプレートのエンジンは、ルートで解決した変数を含むブロックを、
            // そのブロックを出していなくても表示する。ルートにある keyword を中に書くと、結果があっても
            // notFound が出てしまうため、ルートに無い名前（旧 CSE の queries.request と同じ searchTerms）にする。
            $vars['notFound'] = ['searchTerms' => $query->keyword];
        } else {
            $vars['items'] = $items;
            $vars['pager'] = ['pages' => $this->pages($query, $settings, $totalSize, $hasNextToken)];
        }

        $spelling = $this->spelling($response['correctedQuery'] ?? null, $query, $settings);
        if ($spelling !== null) {
            $vars['spelling'] = $spelling;
        }

        return $vars;
    }

    /**
     * @return list<SearchItem>
     */
    private function items(mixed $results, int $start): array
    {
        if (!is_array($results)) {
            return [];
        }
        $items = [];
        foreach ($results as $result) {
            $data = is_array($result) && is_array($result['document'] ?? null)
                ? ($result['document']['derivedStructData'] ?? null)
                : null;
            if (!is_array($data)) {
                continue;
            }
            $link = $this->string($data, 'link');
            if (!$this->isHttpUrl($link)) {
                continue;
            }
            $title = $this->string($data, 'title');
            $htmlTitle = $this->string($data, 'htmlTitle');
            $snippet = $this->snippet($data['snippets'] ?? null);
            $formattedUrl = $this->string($data, 'formattedUrl');
            $htmlFormattedUrl = $this->string($data, 'htmlFormattedUrl');
            $displayLink = $this->string($data, 'displayLink');
            $host = parse_url($link, PHP_URL_HOST);

            $item = [
                'index' => $start + count($items),
                'title' => $title !== '' ? Highlight::toText($title) : Highlight::toText($htmlTitle),
                'htmlTitle' => Highlight::toSafeHtml($htmlTitle !== '' ? $htmlTitle : htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'link' => $link,
                'displayLink' => $displayLink !== '' ? $displayLink : (is_string($host) ? $host : ''),
                'formattedUrl' => $formattedUrl !== '' ? $formattedUrl : $link,
                'htmlFormattedUrl' => Highlight::toSafeHtml($htmlFormattedUrl !== '' ? $htmlFormattedUrl : htmlspecialchars($link, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'snippet' => Highlight::toText($snippet),
                'htmlSnippet' => Highlight::toSafeHtml($snippet),
            ];
            $pagemap = $data['pagemap'] ?? null;
            $item['image'] = is_array($pagemap) ? $this->image($pagemap) : '';
            if (is_array($pagemap) && $pagemap !== []) {
                $item['pagemap'] = $pagemap;
            }
            $items[] = $item;
        }

        return $items;
    }

    private function snippet(mixed $snippets): string
    {
        if (!is_array($snippets)) {
            return '';
        }
        foreach ($snippets as $snippet) {
            if (!is_array($snippet) || !is_string($snippet['snippet'] ?? null)) {
                continue;
            }
            $status = $snippet['snippet_status'] ?? 'SUCCESS';
            if ($status === 'SUCCESS' && trim($snippet['snippet']) !== '') {
                return $snippet['snippet'];
            }
        }

        return '';
    }

    /**
     * サムネイルに使う画像の URL。og:image、なければ cse_image。http(s) 以外は使わない。
     *
     * @param array<mixed> $pagemap
     */
    private function image(array $pagemap): string
    {
        $candidates = [
            ['metatags', 'og:image'],
            ['cse_image', 'src'],
        ];
        foreach ($candidates as [$group, $name]) {
            $entries = $pagemap[$group] ?? null;
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                $url = is_array($entry) && is_string($entry[$name] ?? null) ? trim($entry[$name]) : '';
                if ($this->isHttpUrl($url)) {
                    return $url;
                }
            }
        }

        return '';
    }

    /**
     * totalSize は推定値。返らないときは、表示している件数から分かる範囲の数にする。
     */
    private function totalSize(mixed $totalSize, SearchQuery $query, int $count): int
    {
        $total = is_int($totalSize) ? $totalSize : (is_string($totalSize) && ctype_digit($totalSize) ? (int) $totalSize : 0);
        $atLeast = $count > 0 ? $query->offset() + $count : 0;

        return max($total, $atLeast);
    }

    /**
     * @return SearchQueries
     */
    private function queries(SearchQuery $query, Settings $settings, int $count, int $totalSize, bool $hasNextToken): array
    {
        $request = [
            'searchTerms' => $query->keyword,
            'startIndex' => $query->start,
            'count' => $count,
            'totalResults' => (string) $totalSize,
        ];
        $queries = ['request' => [$request]];
        if ($count === 0) {
            return $queries;
        }
        if ($query->start > 1) {
            $previous = [
                'startIndex' => max(1, $query->start - $settings->pageSize),
                'count' => $settings->pageSize,
            ];
            $queries['previousPage'] = [$previous];
        }
        $nextStart = $query->start + $settings->pageSize;
        if ($hasNextToken && $this->pageOf($nextStart, $settings) <= $settings->maxPages) {
            $next = [
                'startIndex' => $nextStart,
                'count' => $settings->pageSize,
            ];
            $queries['nextPage'] = [$next];
        }

        return $queries;
    }

    /**
     * @return list<array{page: int, startIndex: int, isCurrent: bool}>
     */
    private function pages(SearchQuery $query, Settings $settings, int $totalSize, bool $hasNextToken): array
    {
        $current = $this->pageOf($query->start, $settings);
        $last = $hasNextToken
            ? max($current + 1, (int) ceil($totalSize / $settings->pageSize))
            : $current;
        $last = min($last, $settings->maxPages);
        $first = max(1, min($current - intdiv(self::PAGER_WINDOW, 2) + 1, $last - self::PAGER_WINDOW + 1));
        $last = min($last, $first + self::PAGER_WINDOW - 1);

        $pages = [];
        for ($page = $first; $page <= $last; $page++) {
            $pages[] = [
                'page' => $page,
                'startIndex' => ($page - 1) * $settings->pageSize + 1,
                'isCurrent' => $page === $current,
            ];
        }

        return $pages;
    }

    private function pageOf(int $start, Settings $settings): int
    {
        return intdiv($start - 1, $settings->pageSize) + 1;
    }

    /**
     * @return array{correctedQuery: string, htmlCorrectedQuery: string, isApplied: bool}|null
     */
    private function spelling(mixed $correctedQuery, SearchQuery $query, Settings $settings): ?array
    {
        if ($settings->spellCorrection === Settings::SPELL_OFF || !is_string($correctedQuery)) {
            return null;
        }
        $corrected = trim($correctedQuery);
        if ($corrected === '' || $corrected === $query->keyword) {
            return null;
        }

        return [
            'correctedQuery' => $corrected,
            'htmlCorrectedQuery' => htmlspecialchars($corrected, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'isApplied' => $settings->spellCorrection === Settings::SPELL_AUTO,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    private function string(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? trim($data[$key]) : '';
    }

    private function isHttpUrl(string $url): bool
    {
        return preg_match('#\Ahttps?://[^\s]+\z#i', $url) === 1;
    }
}
