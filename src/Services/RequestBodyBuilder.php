<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * searchLite / search の JSON ボディを組み立てる。
 */
final class RequestBodyBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(Settings $settings, SearchQuery $query): array
    {
        $body = [
            'servingConfig' => $settings->servingConfigName(),
            'query' => $query->keyword,
            'userPseudoId' => $query->userPseudoId,
            'pageSize' => $settings->pageSize,
            // Why not pageToken: pageToken は他のパラメーターをすべて同じにしないと INVALID_ARGUMENT になり、
            // ページ番号のリンクをステートレスに作れないため、offset でページを指定する。
            'offset' => $query->offset(),
            // returnSnippet を指定しないとスニペットが返らない。
            'contentSearchSpec' => [
                'snippetSpec' => ['returnSnippet' => true],
            ],
            // Why not 省略: API にはスペル訂正を止める値が無い。「無効」は提案のみで送り、提案を表示しないことで実現する。
            'spellCorrectionSpec' => [
                'mode' => $settings->spellCorrection === Settings::SPELL_AUTO ? 'AUTO' : 'SUGGESTION_ONLY',
            ],
        ];
        if ($settings->safeSearch) {
            $body['safeSearch'] = true;
        }
        if ($settings->countryCode !== '') {
            $body['params'] = ['user_country_code' => $settings->countryCode];
        }

        return $body;
    }
}
