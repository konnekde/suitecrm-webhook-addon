<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** @var array<string, array<string, mixed>> $viewdefs */
$viewdefs['KonnekWebhookSubscriptions']['DetailView'] = [
    'templateMeta' => [
        'form' => [
            'buttons' => ['EDIT', 'DELETE'],
        ],
        'maxColumns' => '1',
        'widths' => [
            ['label' => '10', 'field' => '30'],
        ],
        'useTabs' => false,
    ],
    'panels' => [
        'default' => [
            ['name'],
            ['module_name'],
            ['events'],
            ['address'],
            ['active'],
        ],
    ],
];
