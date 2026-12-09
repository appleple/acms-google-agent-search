<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Driver;

use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpResponse;
use Acms\Plugins\GoogleAgentSearch\Services\SearchException;

/**
 * Discovery Engine の応答をデコードし、失敗は google.rpc.Status の status から種類を決める。
 */
final class ResponseDecoder
{
    public const ENDPOINT_BASE = 'https://discoveryengine.googleapis.com/v1/';

    /**
     * @param array<string, mixed> $body
     */
    public static function encodeBody(array $body): string
    {
        return json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     * @throws SearchException
     */
    public static function decode(HttpResponse $response): array
    {
        $decoded = json_decode($response->body, true);

        if ($response->status >= 200 && $response->status < 300) {
            if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
                throw new SearchException(SearchException::INVALID_RESPONSE, 'Google の応答を読めませんでした', $response->status);
            }
            /** @var array<string, mixed> $decoded */
            return $decoded;
        }

        $status = '';
        $message = '';
        if (is_array($decoded) && isset($decoded['error']) && is_array($decoded['error'])) {
            $status = is_string($decoded['error']['status'] ?? null) ? $decoded['error']['status'] : '';
            $message = is_string($decoded['error']['message'] ?? null) ? $decoded['error']['message'] : '';
        }

        throw new SearchException(
            self::classify($response->status, $status),
            sprintf('Google の検索に失敗しました（HTTP %d %s）', $response->status, $status),
            $response->status,
            $message
        );
    }

    /**
     * @return SearchException::*
     */
    private static function classify(int $httpStatus, string $status): string
    {
        return match (true) {
            $status === 'FAILED_PRECONDITION' => SearchException::FAILED_PRECONDITION,
            $status === 'RESOURCE_EXHAUSTED', $httpStatus === 429 => SearchException::QUOTA_EXCEEDED,
            $status === 'PERMISSION_DENIED', $status === 'UNAUTHENTICATED',
            $httpStatus === 401, $httpStatus === 403 => SearchException::AUTH_ERROR,
            $status === 'NOT_FOUND', $httpStatus === 404 => SearchException::NOT_FOUND,
            $status === 'INVALID_ARGUMENT', $httpStatus === 400 => SearchException::INVALID_ARGUMENT,
            default => SearchException::HTTP_ERROR,
        };
    }
}
