<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$viewdefs['KonnekWebhookSubscriptions']['EditView'] = array(
    'templateMeta' => array(
        'maxColumns' => '1',
        'widths' => array(
            array('label' => '10', 'field' => '30'),
        ),
        'useTabs' => false,
        'includes' => array(
            array('file' => 'modules/KonnekWebhookSubscriptions/EditView.js'),
        ),
    ),
    'panels' => array(
        'default' => array(
            array('name'),
            array('module_name'),
            array('events'),
            array(
                array(
                    'name' => 'events_hint',
                    'hideLabel' => true,
                    'customCode' => '<div id="events_hint">{$MOD.LBL_EVENTS_HINT}</div>',
                ),
            ),
            array(
                array(
                    'name' => 'events_link_hint',
                    'hideLabel' => true,
                    'customCode' => '<div id="events_link_hint">{$MOD.LBL_EVENTS_LINK_HINT}</div>',
                ),
            ),
            array('address'),
            array(
                array(
                    'name' => 'key_value',
                    'customCode' => '<input type="password" id="key_value" name="key_value" size="30" '
                        . 'autocomplete="new-password" value="{$fields.key_value.value|escape}">',
                ),
            ),
            array(
                array(
                    'name' => 'signing_secret',
                    'customCode' => '<input type="password" id="signing_secret" name="signing_secret" size="30" '
                        . 'autocomplete="new-password" value="{$fields.signing_secret.value|escape}">',
                ),
            ),
            array('active'),
        ),
    ),
);
