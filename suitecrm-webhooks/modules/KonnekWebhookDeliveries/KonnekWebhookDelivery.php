<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

#[\AllowDynamicProperties]
class KonnekWebhookDelivery extends Basic
{
    /** @var bool */
    public $new_schema = true;
    public $module_dir = 'KonnekWebhookDeliveries';
    public $object_name = 'KonnekWebhookDelivery';
    public $table_name = 'konnek_webhook_deliveries';
    public $importable = false;
    /** @var bool */
    public $disable_row_level_security = true;

    /**
     * Only an administrator reads, lists, saves or deletes a delivery: it names the subscription and the record, and
     * holds the message body and the reason it failed. A role cannot widen it.
     *
     * @param string $view
     * @param bool|string $is_owner
     * @param bool|string $in_group
     *
     * @return bool
     */
    public function ACLAccess($view, $is_owner = 'not_set', $in_group = 'not_set')
    {
        /** @var User|null $user */
        $user = $GLOBALS['current_user'];

        return is_admin($user) && parent::ACLAccess($view, $is_owner, $in_group);
    }

    /** @param mixed $interface */
    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
