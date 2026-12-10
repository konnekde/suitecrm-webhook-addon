<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** @var array<string, array<string, mixed>> $viewdefs */
$viewdefs['KonnekWebhookSubscriptions']['EditView'] = [
    'templateMeta' => [
        'maxColumns' => '1',
        'widths' => [
            ['label' => '10', 'field' => '30'],
        ],
        'useTabs' => false,
        'includes' => [
            ['file' => 'modules/KonnekWebhookSubscriptions/EditView.js'],
        ],
    ],
    'panels' => [
        'default' => [
            ['name'],
            ['module_name'],
            ['events'],
            [
                [
                    'name' => 'events_hint',
                    'hideLabel' => true,
                    'customCode' => '<div id="events_hint">{$MOD.LBL_EVENTS_HINT}</div>',
                ],
            ],
            [
                [
                    'name' => 'events_link_hint',
                    'hideLabel' => true,
                    'customCode' => '<div id="events_link_hint">{$MOD.LBL_EVENTS_LINK_HINT}</div>',
                ],
            ],
            ['address'],
            [
                [
                    'name' => 'key_value',
                    'customCode' => '<input type="password" id="key_value" name="key_value" size="30" '
                        . 'autocomplete="new-password">'
                        . '{if !empty($fields.id.value)}<div id="key_value_hint">{$MOD.LBL_KEEP_STORED_HINT}</div>{/if}',
                ],
            ],
            [
                [
                    'name' => 'signing_secret',
                    'customCode' => '<input type="password" id="signing_secret" name="signing_secret" size="30" '
                        . 'autocomplete="new-password">'
                        . '{if !empty($fields.id.value)}<div id="signing_secret_hint">{$MOD.LBL_KEEP_STORED_HINT}</div>{/if}',
                ],
            ],
            ['active'],
        ],
    ],
];
