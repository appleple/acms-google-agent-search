<?php

namespace Acms\Plugins\GoogleAgentSearch\Modules\Get\V2;

use Acms\Modules\Get\V2\Base;
use Acms\Plugins\GoogleAgentSearch\Services\SearchRunner;

/**
 * Twig テンプレート用の検索モジュール。標準テンプレートの GoogleAgentSearch と同じ配列を返す。
 *
 *   {% set search = module('V2_GoogleAgentSearch') %}
 *   {% for item in search.items ?? [] %}
 *     <a href="{{ item.link }}">{{ item.htmlTitle|raw }}</a>
 *   {% endfor %}
 *
 * htmlTitle / htmlSnippet / htmlFormattedUrl は <b> と <br> 以外を取り除いた HTML なので |raw で出力してよい。
 */
class GoogleAgentSearch extends Base
{
    // クエリ文字列の keyword でも検索できるよう、キーワードはグローバルに受け取る。
    protected $scopes = ['keyword' => 'global']; // phpcs:ignore

    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        return SearchRunner::run(
            BID,
            $this->mid,
            $this->keyword,
            $this->Get->get('start')
        );
    }
}
