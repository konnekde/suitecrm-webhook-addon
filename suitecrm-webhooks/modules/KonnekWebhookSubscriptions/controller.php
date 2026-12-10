<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksAdministrator.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksTestMessage.php';

class KonnekWebhookSubscriptionsController extends SugarController
{
    private $refused = false;

    /** A form the browser's checks did not stop comes back with every value and its messages. */
    public function action_save()
    {
        $errors = KonnekWebhooksSubscriptionForm::errors($this->bean);
        if ($errors) {
            $this->refused = true;
            $this->view = 'edit';
            $this->view_object_map['konnek_errors'] = $errors;

            return;
        }
        parent::action_save();
    }

    /** Only an administrator checks the connection; the result is shown above the subscription's page. */
    public function action_send_test()
    {
        KonnekWebhooksAdministrator::only();
        $this->view_object_map['konnek_test_result'] = KonnekWebhooksTestMessage::sendFor($this->bean);
        $this->view = 'detail';
    }

    public function action_settings()
    {
        KonnekWebhooksAdministrator::only();
        $this->view = 'settings';
    }

    /** Both values are saved, or neither: a refused save returns to the form with the values entered. */
    public function action_save_settings()
    {
        KonnekWebhooksAdministrator::only();
        $errors = KonnekWebhooksSettings::errors($_POST);
        if ($errors) {
            $this->view = 'settings';
            $this->view_object_map['konnek_errors'] = $errors;

            return;
        }
        KonnekWebhooksSettings::save($_POST);
        $this->set_redirect('index.php?module=KonnekWebhookSubscriptions&action=settings');
    }

    protected function post_save()
    {
        if (!$this->refused) {
            parent::post_save();
        }
    }
}
