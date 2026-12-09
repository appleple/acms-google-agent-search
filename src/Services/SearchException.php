<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services;

use RuntimeException;
use Throwable;

/**
 * 検索の失敗。テンプレートへはエラーコードだけを渡し、詳細はログに使う。
 */
final class SearchException extends RuntimeException
{
    /** 設定が足りない・不正 */
    public const CONFIG_ERROR = 'config_error';
    /** lite で公開ウェブサイト以外のエンジンを指定した、など */
    public const FAILED_PRECONDITION = 'failed_precondition';
    /** 検索のクォータ超過 */
    public const QUOTA_EXCEEDED = 'quota_exceeded';
    /** API キー・トークンの誤り、権限不足 */
    public const AUTH_ERROR = 'auth_error';
    /** リクエストの値の誤り（不正な API キーもここに含まれる） */
    public const INVALID_ARGUMENT = 'invalid_argument';
    /** プロジェクト・エンジン・servingConfig が見つからない */
    public const NOT_FOUND = 'not_found';
    /** その他の HTTP エラー */
    public const HTTP_ERROR = 'http_error';
    /** 接続できない・タイムアウト */
    public const NETWORK_ERROR = 'network_error';
    /** 応答が JSON として読めない */
    public const INVALID_RESPONSE = 'invalid_response';

    /**
     * @param self::* $errorCode
     * @param array<string, mixed> $context ログに残す追加の情報（秘密情報を入れない）
     */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $httpStatus = 0,
        private readonly string $googleMessage = '',
        private readonly array $context = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @return self::*
     */
    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function googleMessage(): string
    {
        return $this->googleMessage;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
