<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSigner.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';

final class KonnekWebhooksKeyRenewal
{
    /**
     * Fetches new keys from konnek with the keys a delivery was sent with, and stores them in every subscription that
     * still holds those keys. One renewal at a time runs per address and key, and a delivery that finds its keys
     * already replaced renews nothing.
     */
    public static function renew(KonnekWebhookSubscription $sentWith): void
    {
        $lockFile = self::lockFile($sentWith);
        $lock = fopen($lockFile, 'c');
        if ($lock === false) {
            throw new RuntimeException('cannot open ' . $lockFile);
        }
        flock($lock, LOCK_EX);
        try {
            $holders = self::holding((string) $sentWith->address, (string) $sentWith->key_value);
            $renewed = $holders !== [] ? self::fetch($sentWith) : null;
            if ($renewed !== null) {
                self::store($holders, $renewed);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function lockFile(KonnekWebhookSubscription $sentWith): string
    {
        return sys_get_temp_dir() . '/konnek_webhooks_renew_' . sha1($sentWith->address . "\n" . $sentWith->key_value);
    }

    /**
     * @param list<KonnekWebhookSubscription> $holders
     * @param array{key: string, signing_secret: string} $renewed
     */
    private static function store(array $holders, array $renewed): void
    {
        foreach ($holders as $holder) {
            $holder->key_value = $renewed['key'];
            $holder->signing_secret = $renewed['signing_secret'];
            $holder->save();
        }
    }

    /**
     * The subscriptions that hold this key for this address, read from the database.
     *
     * @return list<KonnekWebhookSubscription>
     */
    private static function holding(string $address, string $key): array
    {
        $db = DBManagerFactory::getInstance();
        /** @var KonnekWebhookSubscription $bean */
        $bean = BeanFactory::newBean('KonnekWebhookSubscriptions');
        /** @var list<KonnekWebhookSubscription>|null $subscriptions */
        $subscriptions = $bean->get_full_list(
            '',
            'konnek_webhook_subscriptions.deleted = 0 AND konnek_webhook_subscriptions.address = ' . $db->quoted($address)
        );

        return array_values(array_filter(
            is_array($subscriptions) ? $subscriptions : [],
            fn(KonnekWebhookSubscription $subscription): bool => $subscription->decrypt_after_retrieve((string) $subscription->key_value) === $key
        ));
    }

    /**
     * The key and signing secret konnek answered, or nothing when it did not answer them.
     *
     * @return array{key: string, signing_secret: string}|null
     */
    private static function fetch(KonnekWebhookSubscription $subscription): ?array
    {
        $body = '{}';
        $request = curl_init(rtrim((string) $subscription->address, '/') . '/keys');
        if ($request === false) {
            throw new RuntimeException('cannot start a request to konnek');
        }
        curl_setopt($request, CURLOPT_POST, true);
        curl_setopt($request, CURLOPT_POSTFIELDS, $body);
        curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($request, CURLOPT_TIMEOUT, KonnekWebhooksSettings::timeoutSeconds());
        curl_setopt($request, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $subscription->key_value,
            'Konnek-Signature: ' . KonnekWebhooksSigner::signature($body, (string) $subscription->signing_secret),
        ]);
        $answer = curl_exec($request);
        if (!is_string($answer) || curl_getinfo($request, CURLINFO_HTTP_CODE) !== 200) {
            return null;
        }
        $keys = json_decode($answer, true);
        if (!is_array($keys) || !is_string($keys['key'] ?? null) || !is_string($keys['signing_secret'] ?? null)) {
            return null;
        }

        return ['key' => $keys['key'], 'signing_secret' => $keys['signing_secret']];
    }
}
