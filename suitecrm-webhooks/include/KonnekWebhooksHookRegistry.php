<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksHookRegistry
{
    private const DESCRIPTION = 'konnek webhooks';

    /**
     * The logic hook that carries each dispatcher method, and the events whose subscription asks for it.
     *
     * @var array<string, array{string, list<string>}>
     */
    private const HOOKS = [
        'after_save' => ['afterSave', ['created', 'updated']],
        'after_delete' => ['afterDelete', ['deleted']],
        'after_relationship_add' => ['afterRelationshipAdd', ['linked']],
        'after_relationship_delete' => ['afterRelationshipDelete', ['unlinked']],
    ];

    /**
     * Hooks each of these modules exactly when an active subscription asks for it, and unhooks it otherwise.
     *
     * @param list<string> $moduleNames
     */
    public static function sync(array $moduleNames): void
    {
        foreach (array_unique($moduleNames) as $module) {
            foreach (self::HOOKS as $hook => $carries) {
                self::hook($module, $hook, $carries[0], $carries[1]);
            }
        }
    }

    /** Unhooks every module, whether or not a subscription still names it. */
    public static function removeAll(): void
    {
        $hooksFiles = glob('custom/modules/*/logic_hooks.php');
        foreach ($hooksFiles === false ? [] : $hooksFiles as $hooksFile) {
            foreach (self::HOOKS as $hook => $carries) {
                remove_logic_hook(basename(dirname($hooksFile)), $hook, self::entry($carries[0]));
            }
        }
    }

    /** @param list<string> $events */
    private static function hook(string $module, string $hook, string $method, array $events): void
    {
        if (self::isSubscribed($module, $events)) {
            check_logic_hook_file($module, $hook, self::entry($method));

            return;
        }
        remove_logic_hook($module, $hook, self::entry($method));
    }

    /** @param list<string> $events */
    private static function isSubscribed(string $module, array $events): bool
    {
        $db = DBManagerFactory::getInstance();
        $asked = [];
        foreach ($events as $event) {
            $asked[] = 'events LIKE ' . $db->quoted('%^' . $event . '^%');
        }
        $count = $db->getOne(
            'SELECT COUNT(*) FROM konnek_webhook_subscriptions WHERE deleted = 0 AND active = 1 AND module_name = '
            . $db->quoted($module) . ' AND (' . implode(' OR ', $asked) . ')'
        );

        return (int) $count > 0;
    }

    /** @return array{int, string, string, string, string} */
    private static function entry(string $method): array
    {
        return [
            100,
            self::DESCRIPTION,
            'custom/include/konnek_webhooks/KonnekWebhooksDispatcher.php',
            'KonnekWebhooksDispatcher',
            $method,
        ];
    }
}
