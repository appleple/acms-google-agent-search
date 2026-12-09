<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Http;

use Acms\Plugins\GoogleAgentSearch\Services\SearchException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * a-blog cms 本体に同梱の Guzzle で送る。
 */
final class GuzzleHttpClient implements HttpClient
{
    public function post(string $url, array $headers, string $body, float $timeout): HttpResponse
    {
        try {
            $response = (new Client())->request('POST', $url, [
                'headers' => $headers,
                'body' => $body,
                'timeout' => $timeout,
                'connect_timeout' => min($timeout, 5.0),
                'http_errors' => false,
                'allow_redirects' => false,
            ]);
        } catch (GuzzleException $e) {
            // Why not $e をそのまま渡す: Guzzle の例外メッセージには URL（lite では API キー）が含まれるため、
            // 例外の種類だけを残し、前の例外としてもつながない。
            throw new SearchException(
                SearchException::NETWORK_ERROR,
                'Google への接続に失敗しました',
                0,
                '',
                ['exception' => get_class($e)]
            );
        }

        return new HttpResponse($response->getStatusCode(), (string) $response->getBody());
    }
}
