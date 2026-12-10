<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

#[\AllowDynamicProperties]
class KonnekWebhookSubscription extends Basic
{
    public $new_schema = true;
    public $module_dir = 'KonnekWebhookSubscriptions';
    public $object_name = 'KonnekWebhookSubscription';
    public $table_name = 'konnek_webhook_subscriptions';
    public $importable = false;
    public $disable_row_level_security = true;

    /** Hooks the new module and, when the subscription moved, unhooks the old one. */
    public function save($check_notify = false)
    {
        $moduleBefore = isset($this->fetched_row['module_name']) ? $this->fetched_row['module_name'] : '';
        $result = parent::save($check_notify);
        $this->syncHooks(array($this->module_name, $moduleBefore));

        return $result;
    }

    public function mark_deleted($id)
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->getOne(
            'SELECT module_name FROM konnek_webhook_subscriptions WHERE id = ' . $db->quoted($id)
        );
        parent::mark_deleted($id);
        $this->syncHooks(array($module));
    }

    private function syncHooks(array $moduleNames)
    {
        require_once 'custom/include/konnek_webhooks/KonnekWebhooksHookRegistry.php';
        KonnekWebhooksHookRegistry::sync(array_filter($moduleNames));
    }

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }

        return false;
    }
}
