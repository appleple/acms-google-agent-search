<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class SettingsTest extends TestCase
{
    /**
     * @param array<string, string> $values
     * @param array<string, string> $env
     */
    private function settings(array $values, array $env = []): Settings
    {
        return Settings::fromConfig(
            static fn (string $key): string => $values[$key] ?? '',
            $env
        );
    }

    /**
     * @return array<string, string>
     */
    private function liteValues(): array
    {
        return [
            'google_agent_search_project_id' => 'my-project',
            'google_agent_search_engine_id' => 'my-engine_1',
            'google_agent_search_api_key' => 'AIzaTEST',
        ];
    }

    #[Test]
    public function 未設定の項目は既定値になる(): void
    {
        $settings = $this->settings($this->liteValues());

        $this->assertSame(Settings::MODE_LITE, $settings->mode);
        $this->assertSame('global', $settings->location);
        $this->assertSame('default_search', $settings->servingConfig);
        $this->assertSame(10, $settings->pageSize);
        $this->assertFalse($settings->safeSearch);
        $this->assertSame(Settings::SPELL_AUTO, $settings->spellCorrection);
        $this->assertSame('', $settings->countryCode);
        $this->assertSame(0, $settings->cacheTtl);
        $this->assertSame(10.0, $settings->timeout);
        $this->assertSame(10, $settings->maxPages);
    }

    #[Test]
    public function lite_モードで必須項目がそろっていれば問題がない(): void
    {
        $this->assertSame([], $this->settings($this->liteValues())->problems());
    }

    #[Test]
    public function lite_モードで_API_キーが無いと問題として返す(): void
    {
        $values = $this->liteValues();
        unset($values['google_agent_search_api_key']);

        $this->assertSame(['api_key'], $this->settings($values)->problems());
    }

    #[Test]
    public function standard_モードではサービスアカウントの鍵のパスを必須にする(): void
    {
        $values = $this->liteValues();
        unset($values['google_agent_search_api_key']);
        $values['google_agent_search_mode'] = 'standard';

        $settings = $this->settings($values);

        $this->assertSame(Settings::MODE_STANDARD, $settings->mode);
        $this->assertSame(['service_account_path'], $settings->problems());
    }

    #[Test]
    public function 識別子にパスを壊す文字が含まれていたら問題として返す(): void
    {
        $values = $this->liteValues();
        $values['google_agent_search_project_id'] = '../other';
        $values['google_agent_search_location'] = 'global?x=1';
        $values['google_agent_search_engine_id'] = '';
        $values['google_agent_search_serving_config'] = 'a/b';

        $this->assertSame(
            ['project_id', 'location', 'engine_id', 'serving_config'],
            $this->settings($values)->problems()
        );
    }

    #[Test]
    public function 環境変数の_API_キーとサービスアカウントのパスをコンフィグより優先する(): void
    {
        $values = $this->liteValues();
        $values['google_agent_search_service_account_path'] = '/config/path.json';

        $settings = $this->settings($values, [
            'GOOGLE_AGENT_SEARCH_API_KEY' => 'AIzaENV',
            'GOOGLE_AGENT_SEARCH_SERVICE_ACCOUNT_PATH' => '/env/path.json',
        ]);

        $this->assertSame('AIzaENV', $settings->apiKey);
        $this->assertSame('/env/path.json', $settings->serviceAccountPath);
    }

    #[Test]
    public function 件数は_1_から_50_の範囲に収める(): void
    {
        $values = $this->liteValues();

        $values['google_agent_search_page_size'] = '100';
        $this->assertSame(50, $this->settings($values)->pageSize);

        $values['google_agent_search_page_size'] = '0';
        $this->assertSame(1, $this->settings($values)->pageSize);
    }

    #[Test]
    public function 数値の項目に不正な値が入っていたら既定値を使う(): void
    {
        $values = $this->liteValues();
        $values['google_agent_search_page_size'] = 'abc';
        $values['google_agent_search_cache_ttl'] = '-5';
        $values['google_agent_search_timeout'] = '0';
        $values['google_agent_search_max_pages'] = 'x';

        $settings = $this->settings($values);

        $this->assertSame(10, $settings->pageSize);
        $this->assertSame(0, $settings->cacheTtl);
        $this->assertSame(10.0, $settings->timeout);
        $this->assertSame(10, $settings->maxPages);
    }

    #[Test]
    public function 選択肢の項目に知らない値が入っていたら既定値を使う(): void
    {
        $values = $this->liteValues();
        $values['google_agent_search_mode'] = 'unknown';
        $values['google_agent_search_spell_correction'] = 'unknown';

        $settings = $this->settings($values);

        $this->assertSame(Settings::MODE_LITE, $settings->mode);
        $this->assertSame(Settings::SPELL_AUTO, $settings->spellCorrection);
    }

    #[Test]
    public function 国コードは英字2文字のときだけ小文字にして使う(): void
    {
        $values = $this->liteValues();

        $values['google_agent_search_country_code'] = 'JP';
        $this->assertSame('jp', $this->settings($values)->countryCode);

        $values['google_agent_search_country_code'] = 'japan';
        $this->assertSame('', $this->settings($values)->countryCode);
    }

    #[Test]
    public function servingConfig_のリソース名を組み立てる(): void
    {
        $this->assertSame(
            'projects/my-project/locations/global/collections/default_collection/engines/my-engine_1/servingConfigs/default_search',
            $this->settings($this->liteValues())->servingConfigName()
        );
    }
    #[Test]
    public function モジュール_ID_の設定は検索の条件だけを上書きする(): void
    {
        $blog = $this->liteValues();
        $module = [
            'google_agent_search_engine_id' => 'module-engine',
            'google_agent_search_serving_config' => 'module_config',
            'google_agent_search_page_size' => '5',
            'google_agent_search_max_pages' => '3',
            'google_agent_search_spell_correction' => 'off',
            'google_agent_search_safe_search' => 'on',
            'google_agent_search_country_code' => 'us',
            // 認証情報と接続先はブログの設定から変えられない
            'google_agent_search_api_key' => 'module-key',
            'google_agent_search_project_id' => 'module-project',
            'google_agent_search_mode' => 'standard',
            'google_agent_search_cache_ttl' => '600',
        ];

        $settings = Settings::fromConfig(
            Settings::overlayModuleConfig(
                static fn (string $key): string => $blog[$key] ?? '',
                static fn (string $key): string => $module[$key] ?? ''
            )
        );

        $this->assertSame('module-engine', $settings->engineId);
        $this->assertSame('module_config', $settings->servingConfig);
        $this->assertSame(5, $settings->pageSize);
        $this->assertSame(3, $settings->maxPages);
        $this->assertSame(Settings::SPELL_OFF, $settings->spellCorrection);
        $this->assertTrue($settings->safeSearch);
        $this->assertSame('us', $settings->countryCode);
        $this->assertSame('AIzaTEST', $settings->apiKey);
        $this->assertSame('my-project', $settings->projectId);
        $this->assertSame(Settings::MODE_LITE, $settings->mode);
        $this->assertSame(0, $settings->cacheTtl);
    }

    #[Test]
    public function モジュール_ID_の設定が空の項目はブログの設定を使う(): void
    {
        $blog = $this->liteValues() + [
            'google_agent_search_page_size' => '20',
            'google_agent_search_safe_search' => 'on',
        ];
        $module = ['google_agent_search_page_size' => ' ', 'google_agent_search_safe_search' => ''];

        $settings = Settings::fromConfig(
            Settings::overlayModuleConfig(
                static fn (string $key): string => $blog[$key] ?? '',
                static fn (string $key): string => $module[$key] ?? ''
            )
        );

        $this->assertSame('my-engine_1', $settings->engineId);
        $this->assertSame(20, $settings->pageSize);
        $this->assertTrue($settings->safeSearch);
    }

    #[Test]
    public function モジュール_ID_でセーフサーチを外せる(): void
    {
        $blog = $this->liteValues() + ['google_agent_search_safe_search' => 'on'];
        $module = ['google_agent_search_safe_search' => 'off'];

        $settings = Settings::fromConfig(
            Settings::overlayModuleConfig(
                static fn (string $key): string => $blog[$key] ?? '',
                static fn (string $key): string => $module[$key] ?? ''
            )
        );

        $this->assertFalse($settings->safeSearch);
    }
}
