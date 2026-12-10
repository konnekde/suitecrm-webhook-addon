<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksAdministrator.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';

class KonnekWebhookDeliveriesController extends SugarController
{
    public function action_resend()
    {
        $this->resend(array((string) ($_REQUEST['record'] ?? '')));
    }

    public function action_resend_selected()
    {
        $this->resend((array) ($_REQUEST['selected'] ?? array()));
    }

    public function action_resend_all_failed()
    {
        $this->resend(KonnekWebhooksDeliveries::failedIds());
    }

    /** Only an administrator sends again; the failed ones among these go back to Waiting and are sent in one process. */
    private function resend(array $deliveryIds)
    {
        KonnekWebhooksAdministrator::only();
        $queued = KonnekWebhooksDeliveries::requeue($deliveryIds);
        if ($queued) {
            KonnekWebhooksDeliveries::sendInBackground($queued);
        }
        $this->set_redirect('index.php?module=KonnekWebhookDeliveries&action=index&sending=1');
    }
}
