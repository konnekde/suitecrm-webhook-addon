<?php

$manifest = [
    'acceptable_sugar_flavors' => ['CE'],
    'acceptable_suitecrm_versions' => ['regex_matches' => ['^7\.15\.', '^8\.']],
    'author' => 'konnek',
    // The style works around SuiteCRM's Module Loader template and theme: the grid of uploaded packages writes this
    // description as HTML. Its Install button is a submit and its Delete Package button a plain button, which the
    // theme sets 4px apart, and content-box keeps the column headers from running into each other. SuiteCRM drops
    // the style from the description it keeps for the installed package, so the installed grid is not covered.
    'description' => 'Sends SuiteCRM record changes to konnek'
        . '<style>#patch_downloads .yui-dt-liner{box-sizing:content-box}'
        . '#patch_downloads input[type=button]{margin-bottom:0}</style>',
    'is_uninstallable' => true,
    'name' => 'konnek webhooks',
    'published_date' => '2026-10-23',
    'type' => 'module',
    'version' => '0.0.0',
];

$installdefs = [
    'id' => 'konnek_webhooks',
    'beans' => [
        [
            'module' => 'KonnekWebhookSubscriptions',
            'class' => 'KonnekWebhookSubscription',
            'path' => 'modules/KonnekWebhookSubscriptions/KonnekWebhookSubscription.php',
            'tab' => false,
        ],
        [
            'module' => 'KonnekWebhookDeliveries',
            'class' => 'KonnekWebhookDelivery',
            'path' => 'modules/KonnekWebhookDeliveries/KonnekWebhookDelivery.php',
            'tab' => false,
        ],
    ],
    'copy' => [
        [
            'from' => '<basepath>/modules/KonnekWebhookSubscriptions',
            'to' => 'modules/KonnekWebhookSubscriptions',
        ],
        [
            'from' => '<basepath>/modules/KonnekWebhookDeliveries',
            'to' => 'modules/KonnekWebhookDeliveries',
        ],
        [
            'from' => '<basepath>/include',
            'to' => 'custom/include/konnek_webhooks',
        ],
    ],
    'administration' => [
        ['from' => '<basepath>/administration/konnek_webhooks.php'],
    ],
    'logic_hooks' => [
        [
            'module' => '',
            'hook' => 'after_entry_point',
            'order' => 100,
            'description' => 'konnek webhooks',
            'file' => 'custom/include/konnek_webhooks/KonnekWebhooksFailedCountLabel.php',
            'class' => 'KonnekWebhooksFailedCountLabel',
            'function' => 'afterEntryPoint',
        ],
    ],
    'language' => [
        [
            'from' => '<basepath>/language/Administration.en_us.php',
            'to_module' => 'Administration',
            'language' => 'en_us',
        ],
        [
            'from' => '<basepath>/language/application.en_us.php',
            'to_module' => 'application',
            'language' => 'en_us',
        ],
        [
            'from' => '<basepath>/language/Administration.de_DE.php',
            'to_module' => 'Administration',
            'language' => 'de_DE',
        ],
        [
            'from' => '<basepath>/language/application.de_DE.php',
            'to_module' => 'application',
            'language' => 'de_DE',
        ],
    ],
];
