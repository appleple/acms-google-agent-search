<?php

namespace Acms\Plugins\GoogleAgentSearch;

use ACMS_App;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\Services\Common\InjectTemplate;
use Acms\Services\Facades\Twig;
use RuntimeException;
use Throwable;

/**
 * Google Agent Search（Vertex AI Search / Discovery Engine）でサイト内検索をする。
 * Custom Search JSON API（2027-01-01 終了）の後継として、Json_2Tpl の検索テンプレートを移行できる形で結果を出す。
 */
class ServiceProvider extends ACMS_App
{
    /**
     * V2 モジュールを extension/plugins に置けるのが Ver. 3.2.27 以降のため。
     */
    public const MIN_ACMS_VERSION = '3.2.27';

    /**
     * @var string
     */
    public $version = '0.1.0';

    /**
     * @var string
     */
    public $name = 'Google Agent Search';

    /**
     * @var string
     */
    public $author = 'appleple';

    /**
     * @var bool
     */
    public $module = false;

    /**
     * @var false|string
     */
    public $menu = 'google_agent_search_index';

    /**
     * @var string
     */
    public $desc = 'Google の Agent Search（旧 Vertex AI Search）でサイト内検索をします。';

    /**
     * @return void
     */
    public function init()
    {
        if (!self::isSupportedVersion()) {
            return;
        }

        $inject = InjectTemplate::singleton();
        $inject->add('admin-module-select', PLUGIN_DIR . 'GoogleAgentSearch/template/module-select.html');
        // 表示の条件はモジュール ID の設定（モジュールの編集画面の「表示設定」）で決める。空欄の項目はデフォルト値になる。
        foreach (['GoogleAgentSearch', 'V2_GoogleAgentSearch'] as $moduleName) {
            $inject->add('admin-module-config-' . $moduleName, PLUGIN_DIR . 'GoogleAgentSearch/template/module-config.html');
        }

        // モジュール ID の編集画面では、使う引数（キーワードだけ）を本体の引数ガイダンスに登録する JS を読み込む。
        // Why not admin-module-config-*: 「表示設定」タブは新規作成の画面に出ないため（本体の admin/module/edit.html）。
        if (defined('ADMIN') && ADMIN === 'module_edit') {
            $scriptUrl = '/' . DIR_OFFSET . ltrim(PLUGIN_DIR, '/') . 'GoogleAgentSearch/assets/module-edit.js?v=' . rawurlencode($this->version);
            $inject->add('admin-main', static function () use ($scriptUrl): string {
                return '<script src="' . htmlspecialchars($scriptUrl, ENT_QUOTES, 'UTF-8') . '" defer></script>';
            });
        }

        // 設定ページは自分の画面のときだけ、管理者にだけ差し込む（差し込んだテンプレートの描画では権限が確かめられないため）。
        if (defined('ADMIN') && ADMIN === 'app_' . $this->menu && sessionWithAdministration()) {
            Twig::addTemplatePath(PLUGIN_LIB_DIR . 'GoogleAgentSearch/template', 'google_agent_search');
            $inject->add('admin-main', static function (): string {
                return Twig::renderTemplate('@google_agent_search/admin/main.twig', [
                    'envApiKey' => self::envIsSet(Settings::ENV_API_KEY),
                    'envServiceAccountPath' => self::envIsSet(Settings::ENV_SERVICE_ACCOUNT_PATH),
                    // 変数表・スニペットはプラグインに同梱した静的な HTML をポップアップで開く。
                    'acmsCodeUrl' => '/' . DIR_OFFSET . ltrim(PLUGIN_DIR, '/') . 'GoogleAgentSearch/template/acms-code/',
                ]);
            });
            $inject->add('admin-topicpath', PLUGIN_DIR . 'GoogleAgentSearch/template/admin/topicpath.html');
        }
    }

    /**
     * @return bool
     */
    public function checkRequirements()
    {
        if (self::isSupportedVersion()) {
            return true;
        }
        \AcmsLogger::notice('GoogleAgentSearch: a-blog cms Ver. ' . self::MIN_ACMS_VERSION . ' 以上が必要です', [
            'version' => defined('VERSION') ? VERSION : '',
        ]);

        return false;
    }

    /**
     * テーブルを使わないので、インストール時の準備は無い。
     *
     * @return void
     */
    public function install()
    {
    }

    /**
     * 設定ページで保存したコンフィグ（google_agent_search_ で始まるキー）を全ブログ分消す。
     *
     * @return void
     */
    public function uninstall()
    {
        try {
            $sql = \SQL::newDelete('config');
            $sql->addWhereOpr('config_key', Settings::CONFIG_PREFIX . '%', 'LIKE');
            if (\DB::query($sql->get(dsn()), 'exec') === false) {
                throw new RuntimeException('GoogleAgentSearch: 設定の削除に失敗しました');
            }
        } catch (Throwable $e) {
            throw new RuntimeException('GoogleAgentSearch: 設定の削除に失敗しました', 0, $e);
        }
    }

    /**
     * @return bool
     */
    public function update()
    {
        if (!self::isSupportedVersion()) {
            throw new RuntimeException('GoogleAgentSearch: a-blog cms Ver. ' . self::MIN_ACMS_VERSION . ' 以上が必要です');
        }

        return true;
    }

    /**
     * @return bool
     */
    public function activate()
    {
        return true;
    }

    /**
     * @return bool
     */
    public function deactivate()
    {
        return true;
    }

    private static function isSupportedVersion(): bool
    {
        return defined('VERSION') && version_compare(is_string(VERSION) ? VERSION : "", self::MIN_ACMS_VERSION, '>=');
    }

    private static function envIsSet(string $name): bool
    {
        $value = getenv($name);
        if (!is_string($value) && isset($_ENV[$name]) && is_string($_ENV[$name])) {
            $value = $_ENV[$name];
        }

        return is_string($value) && trim($value) !== '';
    }
}
