<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

function pre_uninstall(): void
{
    require_once 'custom/include/konnek_webhooks/KonnekWebhooksHookRegistry.php';
    require_once 'custom/include/konnek_webhooks/KonnekWebhooksFailedCountLabel.php';
    KonnekWebhooksHookRegistry::removeAll();
    KonnekWebhooksFailedCountLabel::removeAll();
}
