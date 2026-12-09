<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * Google が返すハイライト付きの文字列（一致語が <b> で囲まれ、文字参照でエスケープ済み）を、
 * 出力してよい HTML とプレーンテキストに直す。
 */
final class Highlight
{
    private const TAG_PATTERN = '/(<[^>]*>)/';

    /**
     * <b> と <br> だけを属性なしで残し、それ以外のタグは取り除き、文字はエスケープした HTML を返す。
     */
    public static function toSafeHtml(string $html): string
    {
        $output = '';
        foreach (self::tokens($html) as $token) {
            if (!self::isTag($token)) {
                $output .= htmlspecialchars(self::decode($token), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                continue;
            }
            $output .= match (self::tagName($token)) {
                'b' => '<b>',
                '/b' => '</b>',
                'br' => '<br>',
                default => '',
            };
        }

        return $output;
    }

    /**
     * タグを外し、文字参照をデコードしたテキストを返す。<br> は空白にする。
     */
    public static function toText(string $html): string
    {
        $output = '';
        foreach (self::tokens($html) as $token) {
            if (!self::isTag($token)) {
                $output .= self::decode($token);
                continue;
            }
            if (self::tagName($token) === 'br') {
                $output .= ' ';
            }
        }

        return $output;
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $html): array
    {
        $tokens = preg_split(self::TAG_PATTERN, $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        return $tokens === false ? [] : $tokens;
    }

    private static function isTag(string $token): bool
    {
        return str_starts_with($token, '<') && str_ends_with($token, '>');
    }

    /**
     * `<b class="x">` なら `b`、`</b>` なら `/b`、`<br/>` なら `br` を返す。
     */
    private static function tagName(string $tag): string
    {
        if (preg_match('/\A<\s*(\/?)\s*([A-Za-z][A-Za-z0-9]*)/', $tag, $match) !== 1) {
            return '';
        }

        return $match[1] . strtolower($match[2]);
    }

    private static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
