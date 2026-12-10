<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksPayload.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';

final class KonnekWebhooksDispatcher
{
    private const OWN_MODULES = ['KonnekWebhookSubscriptions', 'KonnekWebhookDeliveries'];

    public function afterSave(SugarBean $bean): void
    {
        $this->deliver($bean, $this->isNew($bean) ? 'created' : 'updated', []);
    }

    /** @param array<string, mixed> $arguments */
    public function afterDelete(SugarBean $bean, string $event, array $arguments): void
    {
        $this->deliver($bean, 'deleted', $arguments);
    }

    /**
     * SuiteCRM fires a relationship hook once per side, so a subscription sees only its own module's side.
     *
     * @param array<string, mixed> $arguments
     */
    public function afterRelationshipAdd(SugarBean $bean, string $event, array $arguments): void
    {
        $this->deliver($bean, 'linked', $arguments);
    }

    /** @param array<string, mixed> $arguments */
    public function afterRelationshipDelete(SugarBean $bean, string $event, array $arguments): void
    {
        $this->deliver($bean, 'unlinked', $arguments);
    }

    /**
     * Queues one delivery per active subscription that asks for this event, and starts sending it.
     *
     * @param array<string, mixed> $arguments
     */
    private function deliver(SugarBean $bean, string $kind, array $arguments): void
    {
        if (in_array($bean->module_dir, self::OWN_MODULES, true)) {
            return;
        }
        foreach ($this->subscriptionsFor($bean->module_dir, $kind) as $subscription) {
            KonnekWebhooksDeliveries::sendInBackground([$this->queue($bean, $kind, $subscription, $arguments)]);
        }
    }

    /**
     * SuiteCRM hands after_save no arguments, so a record is new when its bean was not read from the database and
     * was entered the moment it was last modified; a bean saved with the id of an existing record, unread, is not.
     */
    private function isNew(SugarBean $bean): bool
    {
        return (!is_array($bean->fetched_row) || $bean->fetched_row === []) && $bean->date_entered === $bean->date_modified;
    }

    /** @return list<KonnekWebhookSubscription> */
    private function subscriptionsFor(string $module, string $kind): array
    {
        $db = DBManagerFactory::getInstance();
        /** @var KonnekWebhookSubscription $bean */
        $bean = BeanFactory::newBean('KonnekWebhookSubscriptions');
        /** @var list<KonnekWebhookSubscription>|null $subscriptions */
        $subscriptions = $bean->get_full_list(
            '',
            'konnek_webhook_subscriptions.deleted = 0 AND konnek_webhook_subscriptions.active = 1'
            . ' AND konnek_webhook_subscriptions.module_name = ' . $db->quoted($module)
            . ' AND konnek_webhook_subscriptions.events LIKE ' . $db->quoted('%^' . $kind . '^%')
        );

        return is_array($subscriptions) ? $subscriptions : [];
    }

    /**
     * Writes the delivery as Waiting, straight to its table so that no bean hook runs for it.
     *
     * @param array<string, mixed> $arguments
     */
    private function queue(SugarBean $bean, string $kind, KonnekWebhookSubscription $subscription, array $arguments): string
    {
        /** @var KonnekWebhookDelivery $delivery */
        $delivery = BeanFactory::newBean('KonnekWebhookDeliveries');
        $now = gmdate('Y-m-d H:i:s');
        $id = create_guid();
        $delivery->db->insertParams(
            $delivery->table_name,
            $delivery->field_defs,
            [
                'id' => $id,
                'name' => $bean->get_summary_text(),
                'date_entered' => $now,
                'date_modified' => $now,
                'deleted' => 0,
                'subscription_id' => $subscription->id,
                'module_name' => $bean->module_dir,
                'event' => $kind,
                'record_id' => $bean->id,
                'record_name' => $bean->get_summary_text(),
                'delivery_uuid' => create_guid(),
                // The payload holds text as typed, and insertParams runs from_html on every value; JSON_HEX_AMP writes
                // each ampersand as a unicode escape, so no entity is left in the body for it to decode and the stored
                // body stays the JSON that was encoded.
                'body' => json_encode(
                    KonnekWebhooksPayload::of($bean, $kind, $subscription->name, $arguments),
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_AMP
                ),
                'status' => 'waiting',
                'queued_at' => $now,
            ]
        );

        return $id;
    }
}
