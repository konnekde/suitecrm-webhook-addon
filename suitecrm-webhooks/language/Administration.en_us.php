<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** @var array<string, string> $mod_strings */
$mod_strings['LBL_KONNEK_WEBHOOKS_SECTION'] = 'konnek';
$mod_strings['LBL_KONNEK_WEBHOOKS_SECTION_DESC'] = 'Start a konnektor in konnek when a record changes.';
$mod_strings['LBL_KONNEK_WEBHOOK_SUBSCRIPTIONS_TITLE'] = 'Webhook subscriptions';
$mod_strings['LBL_KONNEK_WEBHOOK_SUBSCRIPTIONS_DESC'] = 'Choose which records start a konnektor, and where konnek is.';
$mod_strings['LBL_KONNEK_WEBHOOK_DELIVERIES_TITLE'] = 'Webhook deliveries';
$mod_strings['LBL_KONNEK_WEBHOOK_DELIVERIES_DESC'] = 'See what was sent to konnek, why it failed, and send it again.';
$mod_strings['LBL_KONNEK_WEBHOOK_FAILED_COUNT'] = '(%d failed)';
$mod_strings['LBL_KONNEK_WEBHOOK_SETTINGS_TITLE'] = 'Webhook settings';
$mod_strings['LBL_KONNEK_WEBHOOK_SETTINGS_DESC'] = 'Set how long to wait for konnek and how long failed messages are kept.';
