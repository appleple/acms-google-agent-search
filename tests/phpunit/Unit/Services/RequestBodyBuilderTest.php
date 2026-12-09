<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services;

use Acms\Plugins\GoogleAgentSearch\Services\RequestBodyBuilder;
use Acms\Plugins\GoogleAgentSearch\Services\SearchQuery;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class RequestBodyBuilderTest extends TestCase
{
    /**
     * @param array<string, string> $overrides
     */
    private function settings(array $overrides = []): Settings
    {
        $values = $overrides + [
            'google_agent_search_project_id' => 'p',
            'google_agent_search_engine_id' => 'e',
            'google_agent_search_api_key' => 'k',
        ];

        return Settings::fromConfig(static fn (string $key): string => $values[$key] ?? '');
    }

    #[Test]
    public function 必須の項目とスニペットの指定を入れる(): void
    {
        $body = (new RequestBodyBuilder())->build(
            $this->settings(),
            new SearchQuery('a-blog cms', 1, 'user-1')
        );

        $this->assertSame([
            'servingConfig' => 'projects/p/locations/global/collections/default_collection/engines/e/servingConfigs/default_search',
            'query' => 'a-blog cms',
            'userPseudoId' => 'user-1',
            'pageSize' => 10,
            'offset' => 0,
            'contentSearchSpec' => [
                'snippetSpec' => ['returnSnippet' => true],
            ],
            'spellCorrectionSpec' => ['mode' => 'AUTO'],
        ], $body);
    }

    #[Test]
    public function start_は_1_始まりなので_offset_は_1_引いた値にする(): void
    {
        $body = (new RequestBodyBuilder())->build($this->settings(), new SearchQuery('q', 21, 'u'));

        $this->assertSame(20, $body['offset']);
    }

    #[Test]
    public function SafeSearch_と国コードを指定したときだけ入れる(): void
    {
        $body = (new RequestBodyBuilder())->build(
            $this->settings([
                'google_agent_search_safe_search' => 'on',
                'google_agent_search_country_code' => 'jp',
                'google_agent_search_page_size' => '20',
            ]),
            new SearchQuery('q', 1, 'u')
        );

        $this->assertTrue($body['safeSearch']);
        $this->assertSame(['user_country_code' => 'jp'], $body['params']);
        $this->assertSame(20, $body['pageSize']);
    }

    #[Test]
    public function スペル訂正を提案のみ_または無効にしたときは自動適用しない(): void
    {
        $builder = new RequestBodyBuilder();

        $suggestion = $builder->build(
            $this->settings(['google_agent_search_spell_correction' => 'suggestion']),
            new SearchQuery('q', 1, 'u')
        );
        $off = $builder->build(
            $this->settings(['google_agent_search_spell_correction' => 'off']),
            new SearchQuery('q', 1, 'u')
        );

        $this->assertSame(['mode' => 'SUGGESTION_ONLY'], $suggestion['spellCorrectionSpec']);
        $this->assertSame(['mode' => 'SUGGESTION_ONLY'], $off['spellCorrectionSpec']);
    }
}
