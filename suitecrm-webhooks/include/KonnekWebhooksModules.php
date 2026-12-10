<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksModules
{
    /**
     * The modules of SuiteCRM's menu by their shown names, sorted, without the add-on's own.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        /** @var list<string> $moduleList */
        /** @var array{moduleList: array<string, string>} $app_list_strings */
        global $moduleList, $app_list_strings;

        $names = [];
        foreach ($moduleList as $module) {
            if (!in_array($module, ['KonnekWebhookSubscriptions', 'KonnekWebhookDeliveries'], true)) {
                $names[$module] = $app_list_strings['moduleList'][$module]
                    ?? $module;
            }
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return ['' => ''] + $names;
    }
}
