<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['KonnekWebhookDelivery'] = array(
    'table' => 'konnek_webhook_deliveries',
    'audited' => false,
    'inline_edit' => false,
    'duplicate_merge' => false,
    'unified_search' => false,
    'fields' => array(
        'subscription_id' => array(
            'name' => 'subscription_id',
            'vname' => 'LBL_SUBSCRIPTION_ID',
            'type' => 'id',
        ),
        'module_name' => array(
            'name' => 'module_name',
            'vname' => 'LBL_MODULE_NAME_FIELD',
            'type' => 'varchar',
            'len' => 100,
        ),
        'event' => array(
            'name' => 'event',
            'vname' => 'LBL_EVENT',
            'type' => 'varchar',
            'len' => 20,
        ),
        'record_id' => array(
            'name' => 'record_id',
            'vname' => 'LBL_RECORD_ID',
            'type' => 'id',
        ),
        'record_name' => array(
            'name' => 'record_name',
            'vname' => 'LBL_RECORD_NAME',
            'type' => 'varchar',
            'len' => 255,
        ),
        'delivery_uuid' => array(
            'name' => 'delivery_uuid',
            'vname' => 'LBL_DELIVERY_UUID',
            'type' => 'id',
        ),
        'body' => array(
            'name' => 'body',
            'vname' => 'LBL_BODY',
            'type' => 'text',
            'dbType' => 'longtext',
        ),
        'status' => array(
            'name' => 'status',
            'vname' => 'LBL_STATUS',
            'type' => 'varchar',
            'len' => 10,
        ),
        'reason_code' => array(
            'name' => 'reason_code',
            'vname' => 'LBL_REASON_CODE',
            'type' => 'varchar',
            'len' => 30,
        ),
        'http_status' => array(
            'name' => 'http_status',
            'vname' => 'LBL_HTTP_STATUS',
            'type' => 'int',
        ),
        'queued_at' => array(
            'name' => 'queued_at',
            'vname' => 'LBL_QUEUED_AT',
            'type' => 'datetime',
        ),
        'sent_at' => array(
            'name' => 'sent_at',
            'vname' => 'LBL_SENT_AT',
            'type' => 'datetime',
        ),
    ),
    'indices' => array(
        'idx_konnek_webhook_deliveries_status' => array(
            'name' => 'idx_konnek_webhook_deliveries_status',
            'type' => 'index',
            'fields' => array('status', 'date_entered'),
        ),
    ),
    'relationships' => array(),
);

VardefManager::createVardef(
    'KonnekWebhookDeliveries',
    'KonnekWebhookDelivery',
    array('basic')
);
