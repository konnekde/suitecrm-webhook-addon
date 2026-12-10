<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php';

/**
 * The subscriptions as a document an administrator keeps and replays into another SuiteCRM. The key and the signing
 * secret are in it as plain text, because the other SuiteCRM encrypts them with a key of its own.
 */
final class KonnekWebhooksSubscriptionBackup
{
    private const MODULE = 'KonnekWebhookSubscriptions';

    public const FORMAT_VERSION = 1;

    /**
     * @return array{format_version: int, subscriptions: list<array<string, mixed>>}
     */
    public static function export(): array
    {
        /** @var KonnekWebhookSubscription $bean */
        $bean = BeanFactory::newBean(self::MODULE);
        /** @var list<KonnekWebhookSubscription>|null $listed */
        $listed = $bean->get_full_list('name', 'konnek_webhook_subscriptions.deleted = 0');
        $subscriptions = [];
        foreach (is_array($listed) ? $listed : [] as $row) {
            // The list leaves the key and the signing secret encrypted; reading one subscription decrypts them.
            /** @var KonnekWebhookSubscription $subscription */
            $subscription = BeanFactory::getBean(self::MODULE, $row->id);
            $subscriptions[] = [
                'name' => $subscription->name,
                'module_name' => $subscription->module_name,
                'events' => unencodeMultienum((string) $subscription->events),
                'address' => $subscription->address,
                'key' => $subscription->key_value,
                'signing_secret' => $subscription->signing_secret,
                'active' => (bool) $subscription->active,
            ];
        }

        return ['format_version' => self::FORMAT_VERSION, 'subscriptions' => $subscriptions];
    }

    /**
     * Creates each subscription of the document that this SuiteCRM does not have yet, one that has the same name,
     * module and address counting as the same, and leaves one it has as it is. The save sets the logic hooks, as a
     * save in the screen does. Nothing is created when any part of the document is refused.
     *
     * @return array{created: int, skipped: int}
     *
     * @throws InvalidArgumentException when the document is not one this add-on wrote
     */
    public static function import(mixed $document): array
    {
        $beans = [];
        foreach (self::entriesOf($document) as $position => $entry) {
            $beans[] = self::beanFor($entry, $position + 1);
        }
        $created = 0;
        foreach ($beans as $bean) {
            if (!self::exists($bean)) {
                $bean->save();
                ++$created;
            }
        }

        return ['created' => $created, 'skipped' => count($beans) - $created];
    }

    /** @return list<mixed> */
    private static function entriesOf(mixed $document): array
    {
        if (!is_array($document) || ($document['format_version'] ?? null) !== self::FORMAT_VERSION) {
            $version = is_array($document) ? $document['format_version'] ?? null : null;
            throw new InvalidArgumentException(
                'unknown format_version (' . (is_scalar($version) ? $version : 'none')
                . '): this add-on reads format_version ' . self::FORMAT_VERSION
            );
        }
        $subscriptions = $document['subscriptions'] ?? null;
        if (!is_array($subscriptions) || !array_is_list($subscriptions)) {
            throw new InvalidArgumentException('"subscriptions" is not a list');
        }

        return $subscriptions;
    }

    private static function beanFor(mixed $entry, int $number): KonnekWebhookSubscription
    {
        $entry = is_array($entry) ? $entry : [];
        $events = $entry['events'] ?? null;
        /** @var KonnekWebhookSubscription $bean */
        $bean = BeanFactory::newBean(self::MODULE);
        $bean->name = self::text($entry, 'name');
        $bean->module_name = self::text($entry, 'module_name');
        $bean->events = encodeMultienumValue(is_array($events) ? array_filter($events, 'is_string') : []);
        $bean->address = self::text($entry, 'address');
        $bean->key_value = self::text($entry, 'key');
        $bean->signing_secret = self::text($entry, 'signing_secret');
        $bean->active = ($entry['active'] ?? false) === true ? '1' : '0';
        $errors = KonnekWebhooksSubscriptionForm::errors($bean);
        if ($errors !== []) {
            $field = array_key_first($errors);
            throw new InvalidArgumentException(
                'subscription ' . $number . ': ' . ($field === 'key_value' ? 'key' : $field) . ': ' . $errors[$field]
            );
        }

        return $bean;
    }

    /** @param array<array-key, mixed> $entry */
    private static function text(array $entry, string $field): string
    {
        $value = $entry[$field] ?? '';

        return is_string($value) ? $value : '';
    }

    private static function exists(KonnekWebhookSubscription $bean): bool
    {
        $db = DBManagerFactory::getInstance();
        $found = $bean->get_full_list('', 'konnek_webhook_subscriptions.deleted = 0'
            . ' AND konnek_webhook_subscriptions.name = ' . $db->quoted($bean->name)
            . ' AND konnek_webhook_subscriptions.module_name = ' . $db->quoted((string) $bean->module_name)
            . ' AND konnek_webhook_subscriptions.address = ' . $db->quoted((string) $bean->address));

        return is_array($found) && $found !== [];
    }
}
