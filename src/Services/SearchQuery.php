<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * 1回の検索の入力。キーワードの空白をそろえ、旧 CSE と同じ 1 始まりの start を持つ。
 */
final class SearchQuery
{
    public const MAX_KEYWORD_LENGTH = 200;

    public readonly string $keyword;

    public readonly int $start;

    public function __construct(string $keyword, int $start, public readonly string $userPseudoId)
    {
        $normalized = preg_replace('/[\s\x{3000}]+/u', ' ', $keyword);
        $this->keyword = mb_substr(trim($normalized ?? $keyword), 0, self::MAX_KEYWORD_LENGTH);
        $this->start = max(1, $start);
    }

    /**
     * URL のクエリ文字列から受け取った値で作る。
     */
    public static function fromInput(string $keyword, string $start, string $userPseudoId): self
    {
        return new self($keyword, ctype_digit($start) ? (int) $start : 1, $userPseudoId);
    }

    /**
     * Discovery Engine の offset（0 始まり）。
     */
    public function offset(): int
    {
        return $this->start - 1;
    }
}
