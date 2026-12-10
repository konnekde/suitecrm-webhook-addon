<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksHookRegistry
{
    private const DESCRIPTION = 'konnek webhooks';

    /** The logic hook that carries each dispatcher method, and the events whose subscription asks for it. */
    private const HOOKS = array(
        'after_save' => array('afterSave', array('created', 'updated')),
        'after_delete' => array('afterDelete', array('deleted')),
        'after_relationship_add' => array('afterRelationshipAdd', array('linked')),
        'after_relationship_delete' => array('afterRelationshipDelete', array('unlinked')),
    );

    /** Hooks each of these modules exactly when an active subscription asks for it, and unhooks it otherwise. */
    public static function sync(array $moduleNames)
    {
        foreach (array_unique($moduleNames) as $module) {
            foreach (self::HOOKS as $hook => $carries) {
                if (self::isSubscribed($module, $carries[1])) {
                    check_logic_hook_file($module, $hook, self::entry($carries[0]));
                } else {
                    remove_logic_hook($module, $hook, self::entry($carries[0]));
                }
            }
        }
    }

    /** Unhooks every module, whether or not a subscription still names it. */
    public static function removeAll()
    {
        foreach (glob('custom/modules/*/logic_hooks.php') as $hooksFile) {
            foreach (self::HOOKS as $hook => $carries) {
                remove_logic_hook(basename(dirname($hooksFile)), $hook, self::entry($carries[0]));
            }
        }
    }

    private static function isSubscribed($module, array $events)
    {
        $db = DBManagerFactory::getInstance();
        $asked = array();
        foreach ($events as $event) {
            $asked[] = 'events LIKE ' . $db->quoted('%^' . $event . '^%');
        }
        $count = $db->getOne(
            "SELECT COUNT(*) FROM konnek_webhook_subscriptions WHERE deleted = 0 AND active = 1 AND module_name = "
            . $db->quoted($module) . ' AND (' . implode(' OR ', $asked) . ')'
        );

        return (int) $count > 0;
    }

    private static function entry($method)
    {
        return array(
            100,
            self::DESCRIPTION,
            'custom/include/konnek_webhooks/KonnekWebhooksDispatcher.php',
            'KonnekWebhooksDispatcher',
            $method,
        );
    }
}
