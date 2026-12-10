<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

function pre_uninstall()
{
    require_once 'custom/include/konnek_webhooks/KonnekWebhooksHookRegistry.php';
    require_once 'custom/include/konnek_webhooks/KonnekWebhooksFailedCountLabel.php';
    KonnekWebhooksHookRegistry::removeAll();
    KonnekWebhooksFailedCountLabel::removeAll();
}
