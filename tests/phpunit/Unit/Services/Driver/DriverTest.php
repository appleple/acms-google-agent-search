<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Services\Driver;

use Acms\Plugins\GoogleAgentSearch\Services\Auth\AccessTokenProvider;
use Acms\Plugins\GoogleAgentSearch\Services\Driver\LiteDriver;
use Acms\Plugins\GoogleAgentSearch\Services\Driver\StandardDriver;
use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpResponse;
use Acms\Plugins\GoogleAgentSearch\Services\SearchException;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;
use Acms\Plugins\GoogleAgentSearch\Tests\Unit\Doubles\FakeHttpClient;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class DriverTest extends TestCase
{
    private function settings(string $mode = 'lite'): Settings
    {
        $values = [
            'google_agent_search_mode' => $mode,
            'google_agent_search_project_id' => 'p',
            'google_agent_search_engine_id' => 'e',
            'google_agent_search_api_key' => 'key with/slash',
            'google_agent_search_service_account_path' => '/secret/sa.json',
            'google_agent_search_timeout' => '5',
        ];

        return Settings::fromConfig(static fn (string $key): string => $values[$key] ?? '');
    }

    #[Test]
    public function lite_は_searchLite_に_API_キーを付けて_POST_する(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, '{"results":[],"totalSize":0}'));

        $response = (new LiteDriver($http))->search($this->settings(), ['query' => 'q']);

        $this->assertSame(['results' => [], 'totalSize' => 0], $response);
        $this->assertCount(1, $http->requests);
        $this->assertSame(
            'https://discoveryengine.googleapis.com/v1/projects/p/locations/global/collections/default_collection/engines/e/servingConfigs/default_search:searchLite?key=key%20with%2Fslash',
            $http->requests[0]['url']
        );
        $this->assertSame(['Content-Type' => 'application/json'], $http->requests[0]['headers']);
        $this->assertSame('{"query":"q"}', $http->requests[0]['body']);
        $this->assertSame(5.0, $http->requests[0]['timeout']);
    }

    #[Test]
    public function standard_は_search_にアクセストークンを付けて_POST_する(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, '{"results":[]}'));
        $tokens = new class implements AccessTokenProvider {
            public function token(Settings $settings): string
            {
                return 'ya29.token';
            }
        };

        (new StandardDriver($http, $tokens))->search($this->settings('standard'), ['query' => 'q']);

        $this->assertSame(
            'https://discoveryengine.googleapis.com/v1/projects/p/locations/global/collections/default_collection/engines/e/servingConfigs/default_search:search',
            $http->requests[0]['url']
        );
        $this->assertSame('Bearer ya29.token', $http->requests[0]['headers']['Authorization']);
    }

    #[Test]
    public function 日本語のクエリはエスケープせずに送る(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, '{}'));

        (new LiteDriver($http))->search($this->settings(), ['query' => '検索 / ワード']);

        $this->assertSame('{"query":"検索 / ワード"}', $http->requests[0]['body']);
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function errorResponses(): iterable
    {
        yield '公開ウェブサイト以外のエンジン' => [400, '{"error":{"code":400,"status":"FAILED_PRECONDITION","message":"m"}}', SearchException::FAILED_PRECONDITION];
        yield 'クォータ超過（status）' => [429, '{"error":{"status":"RESOURCE_EXHAUSTED"}}', SearchException::QUOTA_EXCEEDED];
        yield 'クォータ超過（HTTP のみ）' => [429, 'Too Many Requests', SearchException::QUOTA_EXCEEDED];
        // 実際の searchLite の応答（不正なキー）。status は INVALID_ARGUMENT だが、reason でキーの失敗と分かる
        yield 'キーの誤り' => [400, '{"error":{"code":400,"message":"API key not valid. Please pass a valid API key.","status":"INVALID_ARGUMENT","details":[{"@type":"type.googleapis.com/google.rpc.ErrorInfo","reason":"API_KEY_INVALID","domain":"googleapis.com","metadata":{"service":"discoveryengine.googleapis.com"}}]}}', SearchException::AUTH_ERROR];
        yield 'キーの制限で拒否' => [403, '{"error":{"status":"PERMISSION_DENIED","details":[{"@type":"type.googleapis.com/google.rpc.ErrorInfo","reason":"API_KEY_SERVICE_BLOCKED"}]}}', SearchException::AUTH_ERROR];
        yield 'キー以外の値の誤り' => [400, '{"error":{"status":"INVALID_ARGUMENT","message":"Invalid page size","details":[{"@type":"type.googleapis.com/google.rpc.BadRequest"}]}}', SearchException::INVALID_ARGUMENT];
        yield '権限不足' => [403, '{"error":{"status":"PERMISSION_DENIED"}}', SearchException::AUTH_ERROR];
        yield '認証失敗' => [401, '{"error":{"status":"UNAUTHENTICATED"}}', SearchException::AUTH_ERROR];
        yield 'エンジンが無い' => [404, '{"error":{"status":"NOT_FOUND"}}', SearchException::NOT_FOUND];
        yield 'サーバーエラー' => [503, '<html>unavailable</html>', SearchException::HTTP_ERROR];
        yield '200 だが JSON でない' => [200, 'not json', SearchException::INVALID_RESPONSE];
        yield '200 だがオブジェクトでない' => [200, '[1,2]', SearchException::INVALID_RESPONSE];
    }

    #[Test]
    #[DataProvider('errorResponses')]
    public function 失敗の応答を種類ごとのエラーコードにする(int $status, string $body, string $expectedCode): void
    {
        $http = new FakeHttpClient(new HttpResponse($status, $body));

        try {
            (new LiteDriver($http))->search($this->settings(), ['query' => 'q']);
            $this->fail('SearchException が投げられなかった');
        } catch (SearchException $e) {
            $this->assertSame($expectedCode, $e->errorCode());
        }
    }

    #[Test]
    public function 例外のメッセージに_API_キーを含めない(): void
    {
        $http = new FakeHttpClient(new HttpResponse(400, '{"error":{"status":"INVALID_ARGUMENT","message":"bad"}}'));

        try {
            (new LiteDriver($http))->search($this->settings(), ['query' => 'q']);
            $this->fail('SearchException が投げられなかった');
        } catch (SearchException $e) {
            $this->assertStringNotContainsString('key with', $e->getMessage());
            $this->assertSame(400, $e->httpStatus());
            $this->assertSame('bad', $e->googleMessage());
        }
    }
}
