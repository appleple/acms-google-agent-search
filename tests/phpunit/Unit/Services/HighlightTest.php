<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\Highlight;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class HighlightTest extends TestCase
{
    #[Test]
    public function 一致語の太字タグと改行だけを残す(): void
    {
        $this->assertSame(
            'a-blog <b>cms</b> の<br>ドキュメント',
            Highlight::toSafeHtml('a-blog <b>cms</b> の<br>ドキュメント')
        );
    }

    #[Test]
    public function 太字以外のタグとタグの属性は取り除き文字はエスケープする(): void
    {
        $this->assertSame(
            'x&lt;y &amp; alert(1) <b>ok</b>',
            Highlight::toSafeHtml('x&lt;y &amp; <script>alert(1)</script> <b onclick="evil()">ok</b>')
        );
    }

    #[Test]
    public function エスケープ済みの文字参照を二重にエスケープしない(): void
    {
        $this->assertSame('&quot;A&quot; &amp; B', Highlight::toSafeHtml('&quot;A&quot; &amp; B'));
    }

    #[Test]
    public function テキストにするときはタグを外して文字参照をデコードする(): void
    {
        $this->assertSame('a-blog cms の "検索"', Highlight::toText('a-blog <b>cms</b> の &quot;検索&quot;'));
    }

    #[Test]
    public function 改行タグはテキストでは空白にする(): void
    {
        $this->assertSame('一行目 二行目', Highlight::toText('一行目<br>二行目'));
    }
}
