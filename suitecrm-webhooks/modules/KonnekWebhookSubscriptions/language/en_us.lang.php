<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    'LBL_NAME' => 'Name',
    'LBL_MODULE_NAME_FIELD' => 'Module',
    'LBL_EVENTS' => 'Events',
    'LBL_EVENTS_HINT' => 'Updated is sent each time SuiteCRM saves the record.',
    'LBL_EVENTS_LINK_HINT' => 'If you subscribe both linked modules, one link sends two messages.',
    'LBL_ADDRESS' => 'konnek address',
    'LBL_KEY_VALUE' => 'Key',
    'LBL_SIGNING_SECRET' => 'Signing secret',
    'LBL_ACTIVE' => 'Active',
    'LBL_MODULE_NAME' => 'Webhook subscriptions',
    'LBL_MODULE_TITLE' => 'Webhook subscriptions',
    'LBL_SETTINGS_TITLE' => 'Webhook settings',
    'LBL_TIMEOUT_SECONDS' => 'Wait for konnek at most (seconds)',
    'LBL_TIMEOUT_SECONDS_HINT' => 'If konnek takes longer, the message is marked Failed; you can send it again.',
    'LBL_KEEP_FAILED_DAYS' => 'Keep failed deliveries for (days)',
    'LBL_KEEP_FAILED_DAYS_HINT' => 'Failed messages older than this are deleted and can no longer be sent again.',
    'LBL_CREATE' => 'Create',
    'LBL_SEND_TEST' => 'Send test message',
    'LBL_TEST_ACCEPTED' => 'konnek accepted the test message.',
    'LBL_SAVE' => 'Save',
    'LBL_SETTING_RANGE' => 'Enter a whole number from %d to %d.',
    'LBL_NO_SUBSCRIPTIONS' => 'No subscriptions yet. Create one with the address, key and signing secret konnek showed you.',
    'LBL_KEEP_STORED_HINT' => 'Leave empty to keep the stored value.',
    'LBL_REQUIRED' => 'Required.',
    'LBL_NO_EVENT' => 'Tick at least one event.',
    'LBL_BAD_ADDRESS' => 'Enter the address konnek showed you, starting with http:// or https://.',
];
