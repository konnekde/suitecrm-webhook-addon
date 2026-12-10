<?php
$manifest = array(
    'acceptable_sugar_flavors' => array('CE'),
    'acceptable_suitecrm_versions' => array('regex_matches' => array('^8\.')),
    'author' => 'konnek',
    'description' => 'Starts a konnektor in konnek when a record is created, changed, deleted or linked in SuiteCRM',
    'is_uninstallable' => true,
    'name' => 'konnek webhooks',
    'published_date' => '2026-10-23',
    'type' => 'module',
    'version' => '1.0.0',
);

$installdefs = array(
    'id' => 'konnek_webhooks',
    'beans' => array(
        array(
            'module' => 'KonnekWebhookSubscriptions',
            'class' => 'KonnekWebhookSubscription',
            'path' => 'modules/KonnekWebhookSubscriptions/KonnekWebhookSubscription.php',
            'tab' => false,
        ),
        array(
            'module' => 'KonnekWebhookDeliveries',
            'class' => 'KonnekWebhookDelivery',
            'path' => 'modules/KonnekWebhookDeliveries/KonnekWebhookDelivery.php',
            'tab' => false,
        ),
    ),
    'copy' => array(
        array(
            'from' => '<basepath>/modules/KonnekWebhookSubscriptions',
            'to' => 'modules/KonnekWebhookSubscriptions',
        ),
        array(
            'from' => '<basepath>/modules/KonnekWebhookDeliveries',
            'to' => 'modules/KonnekWebhookDeliveries',
        ),
        array(
            'from' => '<basepath>/include',
            'to' => 'custom/include/konnek_webhooks',
        ),
    ),
    'administration' => array(
        array('from' => '<basepath>/administration/konnek_webhooks.php'),
    ),
    'logic_hooks' => array(
        array(
            'module' => '',
            'hook' => 'after_entry_point',
            'order' => 100,
            'description' => 'konnek webhooks',
            'file' => 'custom/include/konnek_webhooks/KonnekWebhooksFailedCountLabel.php',
            'class' => 'KonnekWebhooksFailedCountLabel',
            'function' => 'afterEntryPoint',
        ),
    ),
    'language' => array(
        array(
            'from' => '<basepath>/language/Administration.en_us.php',
            'to_module' => 'Administration',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/language/application.en_us.php',
            'to_module' => 'application',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/language/Administration.de_DE.php',
            'to_module' => 'Administration',
            'language' => 'de_DE',
        ),
        array(
            'from' => '<basepath>/language/application.de_DE.php',
            'to_module' => 'application',
            'language' => 'de_DE',
        ),
    ),
);
