<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Tests\Unit\Doubles;

use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpClient;
use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpResponse;

/**
 * 送られたリクエストを記録し、決めておいた応答を返す。
 */
final class FakeHttpClient implements HttpClient
{
    /**
     * @var list<array{url: string, headers: array<string, string>, body: string, timeout: float}>
     */
    public array $requests = [];

    public function __construct(private HttpResponse $response)
    {
    }

    public function post(string $url, array $headers, string $body, float $timeout): HttpResponse
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];

        return $this->response;
    }
}
