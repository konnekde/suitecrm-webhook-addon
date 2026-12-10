<?php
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
    public static function renew($sentWith)
    {
        $lock = fopen(self::lockFile($sentWith), 'c');
        flock($lock, LOCK_EX);
        try {
            $holders = self::holding($sentWith->address, $sentWith->key_value);
            $renewed = $holders ? self::fetch($sentWith) : null;
            if ($renewed !== null) {
                self::store($holders, $renewed);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function lockFile($sentWith)
    {
        return sys_get_temp_dir() . '/konnek_webhooks_renew_' . sha1($sentWith->address . "\n" . $sentWith->key_value);
    }

    private static function store(array $holders, array $renewed)
    {
        foreach ($holders as $holder) {
            $holder->key_value = $renewed['key'];
            $holder->signing_secret = $renewed['signing_secret'];
            $holder->save();
        }
    }

    /** The subscriptions that hold this key for this address, read from the database. */
    private static function holding($address, $key)
    {
        $db = DBManagerFactory::getInstance();
        $subscriptions = BeanFactory::newBean('KonnekWebhookSubscriptions')->get_full_list(
            '',
            'konnek_webhook_subscriptions.deleted = 0 AND konnek_webhook_subscriptions.address = ' . $db->quoted($address)
        );

        return array_filter($subscriptions ? $subscriptions : array(), function ($subscription) use ($key) {
            return $subscription->decrypt_after_retrieve($subscription->key_value) === $key;
        });
    }

    /** The key and signing secret konnek answered, or nothing when it did not answer them. */
    private static function fetch($subscription)
    {
        $body = '{}';
        $request = curl_init(rtrim($subscription->address, '/') . '/keys');
        curl_setopt($request, CURLOPT_POST, true);
        curl_setopt($request, CURLOPT_POSTFIELDS, $body);
        curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($request, CURLOPT_TIMEOUT, KonnekWebhooksSettings::timeoutSeconds());
        curl_setopt($request, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . $subscription->key_value,
            'Konnek-Signature: ' . KonnekWebhooksSigner::signature($body, $subscription->signing_secret),
        ));
        $answer = curl_exec($request);
        if (curl_getinfo($request, CURLINFO_HTTP_CODE) !== 200) {
            return null;
        }
        $keys = json_decode($answer, true);

        return isset($keys['key'], $keys['signing_secret']) ? $keys : null;
    }
}
