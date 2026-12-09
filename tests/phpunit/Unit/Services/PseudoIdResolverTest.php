<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\PseudoIdResolver;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class PseudoIdResolverTest extends TestCase
{
    #[Test]
    public function セッションの_Cookie_があればそのハッシュを使う(): void
    {
        $id = (new PseudoIdResolver())->resolve(['acms_sid' => 'session-value'], 'acms_sid');

        $this->assertMatchesRegularExpression('/\Asess-[0-9a-f]{32}\z/', $id);
        $this->assertStringNotContainsString('session-value', $id);
    }

    #[Test]
    public function 同じセッションなら同じ値になる(): void
    {
        $resolver = new PseudoIdResolver();

        $this->assertSame(
            $resolver->resolve(['sid' => 'v'], 'sid'),
            $resolver->resolve(['sid' => 'v'], 'sid')
        );
        $this->assertNotSame(
            $resolver->resolve(['sid' => 'v'], 'sid'),
            $resolver->resolve(['sid' => 'w'], 'sid')
        );
    }

    #[Test]
    public function セッションが無ければ固定の値を使い新しい_Cookie_を作らない(): void
    {
        $this->assertSame(PseudoIdResolver::ANONYMOUS, (new PseudoIdResolver())->resolve([], 'sid'));
        $this->assertSame(PseudoIdResolver::ANONYMOUS, (new PseudoIdResolver())->resolve(['sid' => ''], 'sid'));
    }
}
