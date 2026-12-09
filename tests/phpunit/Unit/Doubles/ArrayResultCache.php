<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Doubles;

use Acms\Plugins\GoogleAgentSearch\Services\Cache\ResultCache;

final class ArrayResultCache implements ResultCache
{
    /**
     * @var array<string, array{value: array<string, mixed>, lifetime: int}>
     */
    public array $items = [];

    public function get(string $key): ?array
    {
        return isset($this->items[$key]) ? $this->items[$key]['value'] : null;
    }

    public function put(string $key, array $value, int $lifetime): void
    {
        $this->items[$key] = ['value' => $value, 'lifetime' => $lifetime];
    }
}
