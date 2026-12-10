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

    /** @param mixed $interface */
    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
