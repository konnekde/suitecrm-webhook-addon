<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

#[\AllowDynamicProperties]
class KonnekWebhookDelivery extends Basic
{
    public $new_schema = true;
    public $module_dir = 'KonnekWebhookDeliveries';
    public $object_name = 'KonnekWebhookDelivery';
    public $table_name = 'konnek_webhook_deliveries';
    public $importable = false;
    public $disable_row_level_security = true;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }

        return false;
    }
}
