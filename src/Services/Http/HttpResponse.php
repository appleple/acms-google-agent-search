<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Http;

final class HttpResponse
{
    public function __construct(public readonly int $status, public readonly string $body)
    {
    }
}
