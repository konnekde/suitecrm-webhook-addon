<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';

final class KonnekWebhooksReasons
{
    private const MODULE = 'KonnekWebhookDeliveries';

    /** The sentence the administrator reads for a reason code, in the language of the administrator's session. */
    public static function textOf(string $reasonCode, int $httpStatus): string
    {
        switch ($reasonCode) {
            case 'timeout':
                $seconds = KonnekWebhooksSettings::timeoutSeconds();

                return $seconds === 1
                    ? translate('LBL_REASON_TIMEOUT_ONE', self::MODULE)
                    : sprintf(translate('LBL_REASON_TIMEOUT', self::MODULE), $seconds);
            case 'error':
                return sprintf(translate('LBL_REASON_ERROR', self::MODULE), $httpStatus);
            default:
                return translate('LBL_REASON_' . strtoupper($reasonCode), self::MODULE);
        }
    }
}
