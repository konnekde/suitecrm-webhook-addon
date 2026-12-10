<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** @var array<string, array<string, mixed>> $dictionary */
$dictionary['KonnekWebhookSubscription'] = [
    'table' => 'konnek_webhook_subscriptions',
    'audited' => true,
    'inline_edit' => false,
    'duplicate_merge' => false,
    'unified_search' => false,
    'fields' => [
        'module_name' => [
            'name' => 'module_name',
            'vname' => 'LBL_MODULE_NAME_FIELD',
            'type' => 'enum',
            'len' => 100,
            'required' => true,
            'massupdate' => false,
            'function' => [
                'name' => 'KonnekWebhooksModules::options',
                'include' => 'custom/include/konnek_webhooks/KonnekWebhooksModules.php',
            ],
        ],
        'events' => [
            'name' => 'events',
            'vname' => 'LBL_EVENTS',
            'type' => 'multienum',
            'dbType' => 'text',
            'options' => 'konnek_webhook_events_dom',
            'required' => true,
            'massupdate' => false,
        ],
        'address' => [
            'name' => 'address',
            'vname' => 'LBL_ADDRESS',
            'type' => 'varchar',
            'len' => 1024,
            'required' => true,
            'massupdate' => false,
        ],
        'key_value' => [
            'name' => 'key_value',
            'vname' => 'LBL_KEY_VALUE',
            'type' => 'encrypt',
            'dbType' => 'text',
            'required' => true,
            'audited' => false,
            'exportable' => false,
            'reportable' => false,
            'massupdate' => false,
        ],
        'signing_secret' => [
            'name' => 'signing_secret',
            'vname' => 'LBL_SIGNING_SECRET',
            'type' => 'encrypt',
            'dbType' => 'text',
            'required' => true,
            'audited' => false,
            'exportable' => false,
            'reportable' => false,
            'massupdate' => false,
        ],
        'active' => [
            'name' => 'active',
            'vname' => 'LBL_ACTIVE',
            'type' => 'bool',
            'default' => '1',
            'massupdate' => false,
        ],
    ],
    'indices' => [],
    'relationships' => [],
];

VardefManager::createVardef(
    'KonnekWebhookSubscriptions',
    'KonnekWebhookSubscription',
    ['basic']
);
