<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksAdministrator
{
    /** Stops the request with SuiteCRM's own refusal unless an administrator makes it. */
    public static function only(): void
    {
        /** @var User|null $user */
        $user = $GLOBALS['current_user'];
        if (!is_admin($user)) {
            /** @var array<string, string> $strings */
            $strings = $GLOBALS['app_strings'];
            echo $strings['ERR_NOT_ADMIN'];
            sugar_cleanup(true);
        }
    }
}
