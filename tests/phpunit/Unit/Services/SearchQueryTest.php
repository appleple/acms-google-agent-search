<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\SearchQuery;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class SearchQueryTest extends TestCase
{
    #[Test]
    public function 全角スペースと連続する空白を半角スペース1つにまとめる(): void
    {
        $this->assertSame('a-blog cms 検索', (new SearchQuery("  a-blog\u{3000}\u{3000}cms \t検索 ", 1, 'u'))->keyword);
    }

    #[Test]
    public function start_が1未満なら1にする(): void
    {
        $this->assertSame(1, (new SearchQuery('q', 0, 'u'))->start);
        $this->assertSame(1, (new SearchQuery('q', -10, 'u'))->start);
    }

    #[Test]
    public function 入力の文字列から_start_を読む(): void
    {
        $this->assertSame(11, SearchQuery::fromInput('q', '11', 'u')->start);
        $this->assertSame(1, SearchQuery::fromInput('q', 'abc', 'u')->start);
        $this->assertSame(1, SearchQuery::fromInput('q', '', 'u')->start);
    }

    #[Test]
    public function 長すぎるキーワードは切り詰める(): void
    {
        $query = new SearchQuery(str_repeat('あ', 300), 1, 'u');

        $this->assertSame(SearchQuery::MAX_KEYWORD_LENGTH, mb_strlen($query->keyword));
    }
}
