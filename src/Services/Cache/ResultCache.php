<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Cache;

interface ResultCache
{
    /**
     * @return array<string, mixed>|null 無い・読めないときは null
     */
    public function get(string $key): ?array;

    /**
     * @param array<string, mixed> $value
     */
    public function put(string $key, array $value, int $lifetime): void;
}
