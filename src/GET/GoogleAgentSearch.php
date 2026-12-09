<?php

namespace Acms\Plugins\GoogleAgentSearch\GET;

use ACMS_Corrector;
use ACMS_GET;
use Acms\Plugins\GoogleAgentSearch\Services\SearchRunner;
use Acms\Services\Facades\Template as TemplateHelper;
use Template;

/**
 * 標準テンプレート用の検索モジュール。
 *
 * 旧 Custom Search JSON API（Json_2Tpl）と同じ変数名で結果を出すので、既存のテンプレートは
 * `Json_2Tpl` を `GoogleAgentSearch` に書き換えるだけで動く。
 *
 *   <!-- BEGIN_MODULE GoogleAgentSearch -->
 *   <!-- BEGIN items:loop -->
 *   <a href="{link}">{htmlTitle}[raw]</a><p>{snippet}</p>
 *   <!-- END items:loop -->
 *   <!-- END_MODULE GoogleAgentSearch -->
 *
 * キーワードは URL コンテキスト（%{KEYWORD}）、ページはクエリ文字列の start（1 始まり）から読む。
 */
class GoogleAgentSearch extends ACMS_GET
{
    // クエリ文字列の keyword でも検索できるよう、キーワードはグローバルに受け取る。
    public $_scope = ['keyword' => 'global']; // phpcs:ignore

    public function get()
    {
        $tpl = new Template($this->tpl, new ACMS_Corrector());
        TemplateHelper::buildModuleField($tpl, $this->mid, $this->showField);

        $vars = SearchRunner::run(
            BID,
            $this->mid,
            $this->keyword,
            $this->Get->get('start')
        );

        return $tpl->render($vars);
    }
}
