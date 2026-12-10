<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksModules
{
    /** The modules of SuiteCRM's menu by their shown names, sorted, without the add-on's own. */
    public static function options()
    {
        global $moduleList, $app_list_strings;

        $names = array();
        foreach ($moduleList as $module) {
            if (!in_array($module, array('KonnekWebhookSubscriptions', 'KonnekWebhookDeliveries'), true)) {
                $names[$module] = isset($app_list_strings['moduleList'][$module])
                    ? $app_list_strings['moduleList'][$module]
                    : $module;
            }
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array('' => '') + $names;
    }
}
