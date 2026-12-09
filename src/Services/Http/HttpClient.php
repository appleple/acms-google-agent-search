<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Http;

use Acms\Plugins\GoogleAgentSearch\Services\SearchException;

interface HttpClient
{
    /**
     * HTTP のステータスにかかわらず応答を返す。接続できないときだけ例外を投げる。
     *
     * @param array<string, string> $headers
     * @throws SearchException 接続できない・タイムアウト（NETWORK_ERROR）
     */
    public function post(string $url, array $headers, string $body, float $timeout): HttpResponse;
}
