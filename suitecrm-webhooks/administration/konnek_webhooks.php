<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksPurge.php';

KonnekWebhooksPurge::run();

$konnek_option_defs = array();
$konnek_option_defs['Administration']['konnek_webhook_subscriptions'] = array(
    'Administration',
    'LBL_KONNEK_WEBHOOK_SUBSCRIPTIONS_TITLE',
    'LBL_KONNEK_WEBHOOK_SUBSCRIPTIONS_DESC',
    './index.php?module=KonnekWebhookSubscriptions&action=index',
);
$konnek_option_defs['Administration']['konnek_webhook_deliveries'] = array(
    'Administration',
    'LBL_KONNEK_WEBHOOK_DELIVERIES_TITLE',
    'LBL_KONNEK_WEBHOOK_DELIVERIES_DESC',
    './index.php?module=KonnekWebhookDeliveries&action=index',
);
$konnek_option_defs['Administration']['konnek_webhook_settings'] = array(
    'Administration',
    'LBL_KONNEK_WEBHOOK_SETTINGS_TITLE',
    'LBL_KONNEK_WEBHOOK_SETTINGS_DESC',
    './index.php?module=KonnekWebhookSubscriptions&action=settings',
);

$admin_group_header[] = array(
    'LBL_KONNEK_WEBHOOKS_SECTION',
    '',
    false,
    $konnek_option_defs,
    'LBL_KONNEK_WEBHOOKS_SECTION_DESC',
    'konnek_webhooks',
);
