<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * The fields are the ones vardefs.php declares; SuiteCRM fills them into the bean by name, so a new bean holds null.
 *
 * @property string|null $module_name
 * @property string|null $events
 * @property string|null $address
 * @property string|null $key_value
 * @property string|null $signing_secret
 * @property string|null $active
 */
#[\AllowDynamicProperties]
class KonnekWebhookSubscription extends Basic
{
    /** @var bool */
    public $new_schema = true;
    public $module_dir = 'KonnekWebhookSubscriptions';
    public $object_name = 'KonnekWebhookSubscription';
    public $table_name = 'konnek_webhook_subscriptions';
    public $importable = false;
    /** @var bool */
    public $disable_row_level_security = true;

    /**
     * Hooks the new module and, when the subscription moved, unhooks the old one.
     *
     * @param bool $check_notify
     */
    public function save($check_notify = false)
    {
        $moduleBefore = is_array($this->fetched_row) ? $this->fetched_row['module_name'] ?? '' : '';
        $result = parent::save($check_notify);
        $this->syncHooks([$this->module_name, $moduleBefore]);

        return $result;
    }

    /**
     * @param string $id
     *
     * @return void
     */
    public function mark_deleted($id)
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->getOne(
            'SELECT module_name FROM konnek_webhook_subscriptions WHERE id = ' . $db->quoted($id)
        );
        parent::mark_deleted($id);
        $this->syncHooks([$module]);
    }

    /** @param mixed $interface */
    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }

    /** @param list<string|false|null> $moduleNames */
    private function syncHooks(array $moduleNames): void
    {
        require_once 'custom/include/konnek_webhooks/KonnekWebhooksHookRegistry.php';
        KonnekWebhooksHookRegistry::sync(array_values(array_filter(
            $moduleNames,
            static fn(string|false|null $module): bool => is_string($module) && $module !== ''
        )));
    }
}
