<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php';

class KonnekWebhookSubscriptionsViewEdit extends ViewEdit
{
    /** Hands the form's script its messages and, for a refused save, the messages to show under each field. */
    public function display()
    {
        parent::display();
        $errors = isset($this->view_object_map['konnek_errors']) ? $this->view_object_map['konnek_errors'] : array();
        $json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_FORCE_OBJECT;
        echo '<script>window.konnekFormMessages = ' . json_encode(KonnekWebhooksSubscriptionForm::messages(), $json)
            . '; window.konnekFormErrors = ' . json_encode($errors, $json) . ';</script>';
    }
}
