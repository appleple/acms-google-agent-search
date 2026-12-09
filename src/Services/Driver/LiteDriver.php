<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Driver;

use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpClient;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;

/**
 * searchLite（API キー認証。公開ウェブサイトのデータストア専用）。
 */
final class LiteDriver implements SearchDriver
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    public function search(Settings $settings, array $body): array
    {
        $url = ResponseDecoder::ENDPOINT_BASE . $settings->servingConfigName()
            . ':searchLite?key=' . rawurlencode($settings->apiKey);

        $response = $this->http->post(
            $url,
            ['Content-Type' => 'application/json'],
            ResponseDecoder::encodeBody($body),
            $settings->timeout
        );

        return ResponseDecoder::decode($response);
    }
}
