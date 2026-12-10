<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** @var array<string, array<string, mixed>> $listViewDefs */
$listViewDefs['KonnekWebhookSubscriptions'] = [
    'NAME' => [
        'width' => '25',
        'label' => 'LBL_NAME',
        'default' => true,
        'link' => true,
    ],
    'MODULE_NAME' => [
        'width' => '20',
        'label' => 'LBL_MODULE_NAME_FIELD',
        'default' => true,
    ],
    'EVENTS' => [
        'width' => '25',
        'label' => 'LBL_EVENTS',
        'default' => true,
    ],
    'ACTIVE' => [
        'width' => '10',
        'label' => 'LBL_ACTIVE',
        'default' => true,
    ],
];
