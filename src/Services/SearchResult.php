<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * 検索の結果。テンプレートに渡す変数と、ログに残すための失敗を持つ。
 *
 * テンプレートに渡す変数の形（標準テンプレートと Twig の両方の契約）:
 *
 * @phpstan-type SearchItem array{
 *     index: int,
 *     title: string,
 *     htmlTitle: string,
 *     link: string,
 *     displayLink: string,
 *     formattedUrl: string,
 *     htmlFormattedUrl: string,
 *     snippet: string,
 *     htmlSnippet: string,
 *     image: string,
 *     pagemap?: array<mixed>
 * }
 * @phpstan-type PageLink array{startIndex: int, count: int}
 * @phpstan-type SearchQueries array{
 *     request: list<array{searchTerms: string, startIndex: int, count: int, totalResults: string}>,
 *     previousPage?: list<PageLink>,
 *     nextPage?: list<PageLink>
 * }
 * @phpstan-type SearchVars array{
 *     keyword: string,
 *     searchStatus: 'idle'|'success'|'empty'|'error',
 *     error?: array{code: string},
 *     isStale?: bool,
 *     items?: list<SearchItem>,
 *     notFound?: array{searchTerms: string},
 *     searchInformation?: array{totalResults: string, formattedTotalResults: string},
 *     queries?: SearchQueries,
 *     pager?: array{pages: list<array{page: int, startIndex: int, isCurrent: bool}>},
 *     spelling?: array{correctedQuery: string, htmlCorrectedQuery: string, isApplied: bool}
 * }
 */
final class SearchResult
{
    /**
     * @param SearchVars $vars
     */
    public function __construct(
        private readonly array $vars,
        private readonly ?SearchException $exception = null,
        private readonly bool $fromCache = false
    ) {
    }

    /**
     * @return SearchVars
     */
    public function vars(): array
    {
        return $this->vars;
    }

    /**
     * 失敗したとき（期限切れのキャッシュで代わりに表示したときを含む）の例外。
     */
    public function exception(): ?SearchException
    {
        return $this->exception;
    }

    public function isFromCache(): bool
    {
        return $this->fromCache;
    }
}
