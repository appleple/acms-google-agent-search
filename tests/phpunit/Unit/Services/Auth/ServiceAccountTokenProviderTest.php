<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services\Auth;

use Acms\Plugins\GoogleAgentSearch\Services\Auth\ServiceAccountTokenProvider;
use Acms\Plugins\GoogleAgentSearch\Services\SearchException;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\Plugins\GoogleAgentSearch\Tests\Unit\Doubles\ArrayResultCache;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class ServiceAccountTokenProviderTest extends TestCase
{
    private string $dir;

    private int $now = 1_000_000;

    private int $fetchCount = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gas-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/public', 0777, true);
        mkdir($this->dir . '/private', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ((array) glob($this->dir . '/*/*') as $file) {
            if (is_string($file)) {
                unlink($file);
            }
        }
        rmdir($this->dir . '/public');
        rmdir($this->dir . '/private');
        rmdir($this->dir);
        parent::tearDown();
    }

    private function writeKey(string $path, string $contents = ''): string
    {
        file_put_contents($path, $contents !== '' ? $contents : json_encode([
            'type' => 'service_account',
            'client_email' => 'search@p.iam.gserviceaccount.com',
            'private_key' => 'dummy',
        ]));

        return $path;
    }

    private function settings(string $path): Settings
    {
        $values = [
            'google_agent_search_mode' => 'standard',
            'google_agent_search_service_account_path' => $path,
        ];

        return Settings::fromConfig(static fn (string $key): string => $values[$key] ?? '');
    }

    private function provider(ArrayResultCache $cache, int $expiresIn = 3600): ServiceAccountTokenProvider
    {
        return new ServiceAccountTokenProvider(
            $cache,
            $this->dir . '/public',
            fn (): int => $this->now,
            function (array $key) use ($expiresIn): array {
                $this->fetchCount++;
                return ['access_token' => 'token-' . $this->fetchCount, 'expires_in' => $expiresIn];
            }
        );
    }

    private function assertConfigError(callable $callback): void
    {
        try {
            $callback();
            $this->fail('SearchException が投げられなかった');
        } catch (SearchException $e) {
            $this->assertSame(SearchException::CONFIG_ERROR, $e->errorCode());
        }
    }

    #[Test]
    public function 鍵からトークンを取得し期限の少し前まで使い回す(): void
    {
        $cache = new ArrayResultCache();
        $path = $this->writeKey($this->dir . '/private/key.json');

        $first = $this->provider($cache)->token($this->settings($path));
        $this->now += 3600 - 301;
        $second = $this->provider($cache)->token($this->settings($path));
        $this->now += 2;
        $third = $this->provider($cache)->token($this->settings($path));

        $this->assertSame('token-1', $first);
        $this->assertSame('token-1', $second);
        $this->assertSame('token-2', $third);
    }

    #[Test]
    public function 鍵のファイルが無ければ設定エラーにする(): void
    {
        $this->assertConfigError(fn () => $this->provider(new ArrayResultCache())->token($this->settings($this->dir . '/private/none.json')));
    }

    #[Test]
    public function 公開ディレクトリの中の鍵は使わない(): void
    {
        $path = $this->writeKey($this->dir . '/public/key.json');

        $this->assertConfigError(fn () => $this->provider(new ArrayResultCache())->token($this->settings($path)));
        $this->assertSame(0, $this->fetchCount);
    }

    #[Test]
    public function サービスアカウントの鍵でなければ設定エラーにする(): void
    {
        $path = $this->writeKey($this->dir . '/private/key.json', '{"type":"authorized_user"}');

        $this->assertConfigError(fn () => $this->provider(new ArrayResultCache())->token($this->settings($path)));
    }

    #[Test]
    public function トークンが返らなければ認証エラーにする(): void
    {
        $path = $this->writeKey($this->dir . '/private/key.json');
        $provider = new ServiceAccountTokenProvider(
            new ArrayResultCache(),
            $this->dir . '/public',
            fn (): int => $this->now,
            static fn (array $key): array => ['error' => 'invalid_grant']
        );

        try {
            $provider->token($this->settings($path));
            $this->fail('SearchException が投げられなかった');
        } catch (SearchException $e) {
            $this->assertSame(SearchException::AUTH_ERROR, $e->errorCode());
        }
    }
}
