<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksAdministrator.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksTestMessage.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksUpdate.php';

class KonnekWebhookSubscriptionsController extends SugarController
{
    private bool $refused = false;

    /** Every screen and action of the module is the administrator's: the subscriptions hold the key and the signing secret. */
    public function process(): void
    {
        KonnekWebhooksAdministrator::only();
        parent::process();
    }

    /** A form the browser's checks did not stop comes back with every value and its messages. */
    public function action_save(): void
    {
        /** @var KonnekWebhookSubscription $subscription */
        $subscription = $this->bean;
        $subscription->keepStoredSecretsWhenEmpty();
        $errors = KonnekWebhooksSubscriptionForm::errors($subscription);
        if ($errors !== []) {
            $this->refused = true;
            $this->view = 'edit';
            $this->view_object_map['konnek_errors'] = $errors;

            return;
        }
        parent::action_save();
    }

    /** Only an administrator checks the connection; the result is shown above the subscription's page. */
    public function action_send_test(): void
    {
        KonnekWebhooksAdministrator::only();
        /** @var KonnekWebhookSubscription $subscription */
        $subscription = $this->bean;
        $this->view_object_map['konnek_test_result'] = KonnekWebhooksTestMessage::sendFor($subscription);
        $this->view = 'detail';
    }

    public function action_settings(): void
    {
        KonnekWebhooksAdministrator::only();
        $this->view = 'settings';
    }

    /** Asks GitHub for the latest release only when the administrator asks; the answer shows on the settings screen. */
    public function action_check_update(): void
    {
        KonnekWebhooksAdministrator::only();
        $this->view_object_map['konnek_latest'] = KonnekWebhooksUpdate::latest() ?? 'failed';
        $this->view = 'settings';
    }

    /**
     * Installs the version the administrator clicked when it is still GitHub's latest release and matches its
     * checksum. The settings screen then says how it went, drawn by the code just installed.
     */
    public function action_update(): void
    {
        KonnekWebhooksAdministrator::only();
        $clicked = $_POST['version'] ?? '';
        $clicked = is_string($clicked) && preg_match('/^\d+\.\d+\.\d+$/', $clicked) === 1 ? $clicked : '';
        $outcome = KonnekWebhooksUpdate::update($clicked);
        $this->set_redirect('index.php?module=KonnekWebhookSubscriptions&action=settings&update=' . $outcome . '&version=' . $clicked);
    }

    /** Both values are saved, or neither: a refused save returns to the form with the values entered. */
    public function action_save_settings(): void
    {
        KonnekWebhooksAdministrator::only();
        $errors = KonnekWebhooksSettings::errors($_POST);
        if ($errors !== []) {
            $this->view = 'settings';
            $this->view_object_map['konnek_errors'] = $errors;

            return;
        }
        KonnekWebhooksSettings::save($_POST);
        $this->set_redirect('index.php?module=KonnekWebhookSubscriptions&action=settings');
    }

    protected function post_save(): void
    {
        if (!$this->refused) {
            parent::post_save();
        }
    }
}
