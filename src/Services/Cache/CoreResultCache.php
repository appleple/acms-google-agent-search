<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Cache;

use Acms\Services\Facades\Cache;
use Throwable;

/**
 * a-blog cms 本体の一時キャッシュ（Cache::temp()）に保存する。
 * キャッシュが使えなくても検索は続けられるため、失敗は握りつぶしてキャッシュなしとして扱う。
 */
final class CoreResultCache implements ResultCache
{
    public function get(string $key): ?array
    {
        try {
            $value = Cache::temp()->get($key);
        } catch (Throwable) {
            return null;
        }
        if (!is_array($value)) {
            return null;
        }
        /** @var array<string, mixed> $value */
        return $value;
    }

    public function put(string $key, array $value, int $lifetime): void
    {
        try {
            Cache::temp()->put($key, $value, $lifetime);
        } catch (Throwable) {
            // キャッシュなしで動かす
        }
    }
}
