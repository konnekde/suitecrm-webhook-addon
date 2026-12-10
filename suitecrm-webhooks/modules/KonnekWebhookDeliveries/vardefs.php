<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** @var array<string, array<string, mixed>> $dictionary */
$dictionary['KonnekWebhookDelivery'] = [
    'table' => 'konnek_webhook_deliveries',
    'audited' => false,
    'inline_edit' => false,
    'duplicate_merge' => false,
    'unified_search' => false,
    'fields' => [
        'subscription_id' => [
            'name' => 'subscription_id',
            'vname' => 'LBL_SUBSCRIPTION_ID',
            'type' => 'id',
        ],
        'module_name' => [
            'name' => 'module_name',
            'vname' => 'LBL_MODULE_NAME_FIELD',
            'type' => 'varchar',
            'len' => 100,
        ],
        'event' => [
            'name' => 'event',
            'vname' => 'LBL_EVENT',
            'type' => 'varchar',
            'len' => 20,
        ],
        'record_id' => [
            'name' => 'record_id',
            'vname' => 'LBL_RECORD_ID',
            'type' => 'id',
        ],
        'record_name' => [
            'name' => 'record_name',
            'vname' => 'LBL_RECORD_NAME',
            'type' => 'varchar',
            'len' => 255,
        ],
        'delivery_uuid' => [
            'name' => 'delivery_uuid',
            'vname' => 'LBL_DELIVERY_UUID',
            'type' => 'id',
        ],
        'body' => [
            'name' => 'body',
            'vname' => 'LBL_BODY',
            'type' => 'text',
            'dbType' => 'longtext',
        ],
        'status' => [
            'name' => 'status',
            'vname' => 'LBL_STATUS',
            'type' => 'varchar',
            'len' => 10,
        ],
        'reason_code' => [
            'name' => 'reason_code',
            'vname' => 'LBL_REASON_CODE',
            'type' => 'varchar',
            'len' => 30,
        ],
        'http_status' => [
            'name' => 'http_status',
            'vname' => 'LBL_HTTP_STATUS',
            'type' => 'int',
        ],
        'queued_at' => [
            'name' => 'queued_at',
            'vname' => 'LBL_QUEUED_AT',
            'type' => 'datetime',
        ],
        'sent_at' => [
            'name' => 'sent_at',
            'vname' => 'LBL_SENT_AT',
            'type' => 'datetime',
        ],
    ],
    'indices' => [
        'idx_konnek_webhook_deliveries_status' => [
            'name' => 'idx_konnek_webhook_deliveries_status',
            'type' => 'index',
            'fields' => ['status', 'date_entered'],
        ],
    ],
    'relationships' => [],
];

VardefManager::createVardef(
    'KonnekWebhookDeliveries',
    'KonnekWebhookDelivery',
    ['basic']
);
