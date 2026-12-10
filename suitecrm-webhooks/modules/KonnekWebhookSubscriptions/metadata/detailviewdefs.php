<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$viewdefs['KonnekWebhookSubscriptions']['DetailView'] = array(
    'templateMeta' => array(
        'form' => array(
            'buttons' => array('EDIT', 'DELETE'),
        ),
        'maxColumns' => '1',
        'widths' => array(
            array('label' => '10', 'field' => '30'),
        ),
        'useTabs' => false,
    ),
    'panels' => array(
        'default' => array(
            array('name'),
            array('module_name'),
            array('events'),
            array('address'),
            array('active'),
        ),
    ),
);
