<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksAdministrator
{
    /** Stops the request with SuiteCRM's own refusal unless an administrator makes it. */
    public static function only()
    {
        if (!is_admin($GLOBALS['current_user'])) {
            echo $GLOBALS['app_strings']['ERR_NOT_ADMIN'];
            sugar_cleanup(true);
        }
    }
}
