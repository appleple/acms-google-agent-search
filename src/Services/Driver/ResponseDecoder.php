<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Driver;

use Acms\Plugins\GoogleAgentSearch\Services\Http\HttpResponse;
use Acms\Plugins\GoogleAgentSearch\Services\SearchException;

/**
 * Discovery Engine の応答をデコードし、失敗は google.rpc.Status の status と ErrorInfo の reason から種類を決める。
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
        $reasons = [];
        if (is_array($decoded) && isset($decoded['error']) && is_array($decoded['error'])) {
            $status = is_string($decoded['error']['status'] ?? null) ? $decoded['error']['status'] : '';
            $message = is_string($decoded['error']['message'] ?? null) ? $decoded['error']['message'] : '';
            $reasons = self::reasons($decoded['error']['details'] ?? null);
        }

        throw new SearchException(
            self::classify($response->status, $status, $reasons),
            sprintf('Google の検索に失敗しました（HTTP %d %s）', $response->status, $status),
            $response->status,
            $message
        );
    }

    /**
     * google.rpc.ErrorInfo の reason を取り出す。
     *
     * @return list<string>
     */
    private static function reasons(mixed $details): array
    {
        if (!is_array($details)) {
            return [];
        }
        $reasons = [];
        foreach ($details as $detail) {
            if (is_array($detail) && is_string($detail['reason'] ?? null)) {
                $reasons[] = $detail['reason'];
            }
        }

        return $reasons;
    }

    /**
     * API キーの失敗は reason（API_KEY_INVALID など）で判定する。
     *
     * Why not status だけで判定: 不正なキーは status が INVALID_ARGUMENT（HTTP 400）で返り、
     * 他の値の誤りと区別できないため（searchLite の実際の応答で確認）。
     *
     * @param list<string> $reasons
     * @return SearchException::*
     */
    private static function classify(int $httpStatus, string $status, array $reasons = []): string
    {
        foreach ($reasons as $reason) {
            if (str_starts_with($reason, 'API_KEY_')) {
                return SearchException::AUTH_ERROR;
            }
        }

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
