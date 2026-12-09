<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * Discovery Engine に渡す userPseudoId（個人情報を含まない利用者の識別子）を決める。
 * 既にあるセッションの Cookie のハッシュを使い、無ければ固定の値にする。
 *
 * Why not 新しい Cookie を発行する: 未ログインのページでセッションや Cookie を作ると、
 * ページキャッシュや CDN のキャッシュが効かなくなるため。
 */
final class PseudoIdResolver
{
    public const ANONYMOUS = 'anonymous';

    /**
     * @param array<array-key, mixed> $cookies
     */
    public function resolve(array $cookies, string $sessionName): string
    {
        $value = $cookies[$sessionName] ?? null;
        if (!is_string($value) || $value === '') {
            return self::ANONYMOUS;
        }

        return 'sess-' . substr(hash('sha256', 'google-agent-search:' . $value), 0, 32);
    }
}
