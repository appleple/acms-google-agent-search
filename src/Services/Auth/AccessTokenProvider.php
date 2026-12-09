<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleAgentSearch\Services\Auth;

use Acms\Plugins\GoogleAgentSearch\Services\SearchException;
use Acms\Plugins\GoogleAgentSearch\Services\Settings;

interface AccessTokenProvider
{
    /**
     * @throws SearchException 鍵を読めない（CONFIG_ERROR）、トークンを取得できない（AUTH_ERROR）
     */
    public function token(Settings $settings): string;
}
