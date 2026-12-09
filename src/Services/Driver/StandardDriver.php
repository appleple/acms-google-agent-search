<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Driver;

use Acms\Plugins\GoogleAgentSearch\Services\Auth\AccessTokenProvider;
use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpClient;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;

/**
 * search（サービスアカウントの OAuth 2.0 アクセストークンで認証する）。
 */
final class StandardDriver implements SearchDriver
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly AccessTokenProvider $tokens
    ) {
    }

    public function search(Settings $settings, array $body): array
    {
        $url = ResponseDecoder::ENDPOINT_BASE . $settings->servingConfigName() . ':search';

        $response = $this->http->post(
            $url,
            [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $this->tokens->token($settings),
            ],
            ResponseDecoder::encodeBody($body),
            $settings->timeout
        );

        return ResponseDecoder::decode($response);
    }
}
