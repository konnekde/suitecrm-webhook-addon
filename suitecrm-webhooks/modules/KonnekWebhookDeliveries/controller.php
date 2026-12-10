<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksAdministrator.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';

class KonnekWebhookDeliveriesController extends SugarController
{
    /** Every screen and action of the module is the administrator's: a delivery carries the message that was sent. */
    public function process(): void
    {
        KonnekWebhooksAdministrator::only();
        parent::process();
    }

    public function action_resend(): void
    {
        $record = $_REQUEST['record'] ?? '';
        $this->resend([is_string($record) ? $record : '']);
    }

    public function action_resend_selected(): void
    {
        $selected = $_REQUEST['selected'] ?? [];
        $this->resend(array_values(array_filter(is_array($selected) ? $selected : [$selected], 'is_string')));
    }

    public function action_resend_all_failed(): void
    {
        $this->resend(KonnekWebhooksDeliveries::failedIds());
    }

    /**
     * Only an administrator sends again; the failed ones among these go back to Waiting and are sent in one process.
     *
     * @param list<string> $deliveryIds
     */
    private function resend(array $deliveryIds): void
    {
        KonnekWebhooksAdministrator::only();
        $queued = KonnekWebhooksDeliveries::requeue($deliveryIds);
        if ($queued !== []) {
            KonnekWebhooksDeliveries::sendInBackground($queued);
        }
        $this->set_redirect('index.php?module=KonnekWebhookDeliveries&action=index&sending=1');
    }
}
