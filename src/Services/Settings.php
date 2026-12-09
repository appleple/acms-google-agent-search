<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

/**
 * プラグインの設定値。コンフィグの文字列を型付きの値に直し、既定値と範囲をそろえる。
 */
final class Settings
{
    public const MODE_LITE = 'lite';
    public const MODE_STANDARD = 'standard';

    public const SPELL_AUTO = 'auto';
    public const SPELL_SUGGESTION = 'suggestion';
    public const SPELL_OFF = 'off';

    public const CONFIG_PREFIX = 'google_agent_search_';

    public const ENV_API_KEY = 'GOOGLE_AGENT_SEARCH_API_KEY';
    public const ENV_SERVICE_ACCOUNT_PATH = 'GOOGLE_AGENT_SEARCH_SERVICE_ACCOUNT_PATH';

    /**
     * モジュール ID ごとに変えられる設定（接頭辞を除いた名前）。設置する場所ごとに変えたくなる検索の条件だけにする。
     *
     * Why not 全項目: 認証情報・プロジェクト・接続先はブログで一つに決まり、モジュールごとに変えると
     * 秘密情報の置き場所が散らばるうえ、どの設定で動いているかを管理画面で追えなくなるため。
     */
    public const MODULE_OVERRIDABLE = [
        'engine_id',
        'serving_config',
        'page_size',
        'max_pages',
        'spell_correction',
        'safe_search',
        'country_code',
    ];

    private const IDENTIFIER_PATTERN = '/\A[A-Za-z0-9_-]+\z/';

    /**
     * @param self::MODE_* $mode
     * @param self::SPELL_* $spellCorrection
     */
    private function __construct(
        public readonly string $mode,
        public readonly string $projectId,
        public readonly string $location,
        public readonly string $engineId,
        public readonly string $servingConfig,
        public readonly string $apiKey,
        public readonly string $serviceAccountPath,
        public readonly int $pageSize,
        public readonly bool $safeSearch,
        public readonly string $spellCorrection,
        public readonly string $countryCode,
        public readonly int $cacheTtl,
        public readonly float $timeout,
        public readonly int $maxPages,
    ) {
    }

    /**
     * @param callable(string): string $config コンフィグのキーから値を返す
     * @param array<string, string> $env 環境変数（API キーなどの秘密情報はコンフィグより優先する）
     */
    public static function fromConfig(callable $config, array $env = []): self
    {
        $get = static fn (string $name): string => trim($config(self::CONFIG_PREFIX . $name));
        $fromEnv = static fn (string $name, string $fallback): string
            => isset($env[$name]) && trim($env[$name]) !== '' ? trim($env[$name]) : $fallback;

        $mode = $get('mode') === self::MODE_STANDARD ? self::MODE_STANDARD : self::MODE_LITE;
        $spell = match ($get('spell_correction')) {
            self::SPELL_SUGGESTION => self::SPELL_SUGGESTION,
            self::SPELL_OFF => self::SPELL_OFF,
            default => self::SPELL_AUTO,
        };
        $country = strtolower($get('country_code'));

        return new self(
            mode: $mode,
            projectId: $get('project_id'),
            location: self::orDefault($get('location'), 'global'),
            engineId: $get('engine_id'),
            servingConfig: self::orDefault($get('serving_config'), 'default_search'),
            apiKey: $fromEnv(self::ENV_API_KEY, $get('api_key')),
            serviceAccountPath: $fromEnv(self::ENV_SERVICE_ACCOUNT_PATH, $get('service_account_path')),
            pageSize: self::intInRange($get('page_size'), 10, 1, 50, true),
            safeSearch: $get('safe_search') === 'on',
            spellCorrection: $spell,
            countryCode: preg_match('/\A[a-z]{2}\z/', $country) === 1 ? $country : '',
            cacheTtl: self::intInRange($get('cache_ttl'), 0, 0, 86400, false),
            timeout: (float) self::intInRange($get('timeout'), 10, 1, 60, false),
            maxPages: self::intInRange($get('max_pages'), 10, 1, 100, true),
        );
    }

    /**
     * ブログのコンフィグにモジュール ID のコンフィグを重ねる。上書きするのは MODULE_OVERRIDABLE の項目のうち、
     * モジュール側が空でないものだけ（空は「ブログの設定に従う」の意味）。
     *
     * @param callable(string): string $blog
     * @param callable(string): string $module
     * @return \Closure(string): string
     */
    public static function overlayModuleConfig(callable $blog, callable $module): \Closure
    {
        $overridable = array_map(static fn (string $name): string => self::CONFIG_PREFIX . $name, self::MODULE_OVERRIDABLE);

        return static function (string $key) use ($blog, $module, $overridable): string {
            if (in_array($key, $overridable, true)) {
                $value = $module($key);
                if (trim($value) !== '') {
                    return $value;
                }
            }

            return $blog($key);
        };
    }

    /**
     * 足りない・不正な設定の名前（コンフィグのキーから接頭辞を除いたもの）を返す。空なら検索できる。
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        foreach (
            [
                'project_id' => $this->projectId,
                'location' => $this->location,
                'engine_id' => $this->engineId,
                'serving_config' => $this->servingConfig,
            ] as $name => $value
        ) {
            if (preg_match(self::IDENTIFIER_PATTERN, $value) !== 1) {
                $problems[] = $name;
            }
        }
        if ($this->mode === self::MODE_LITE && $this->apiKey === '') {
            $problems[] = 'api_key';
        }
        if ($this->mode === self::MODE_STANDARD && $this->serviceAccountPath === '') {
            $problems[] = 'service_account_path';
        }

        return $problems;
    }

    /**
     * リクエストの servingConfig とエンドポイントのパスに使うリソース名。
     */
    public function servingConfigName(): string
    {
        return sprintf(
            'projects/%s/locations/%s/collections/default_collection/engines/%s/servingConfigs/%s',
            $this->projectId,
            $this->location,
            $this->engineId,
            $this->servingConfig
        );
    }

    private static function orDefault(string $value, string $default): string
    {
        return $value === '' ? $default : $value;
    }

    /**
     * @param bool $clamp 範囲外の数値を範囲に収めるなら true、既定値に戻すなら false
     */
    private static function intInRange(string $value, int $default, int $min, int $max, bool $clamp): int
    {
        if (preg_match('/\A-?\d+\z/', $value) !== 1) {
            return $default;
        }
        $number = (int) $value;
        if ($number >= $min && $number <= $max) {
            return $number;
        }

        return $clamp ? max($min, min($max, $number)) : $default;
    }
}
