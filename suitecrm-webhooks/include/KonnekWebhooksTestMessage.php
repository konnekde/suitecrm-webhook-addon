<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksPayload.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksReasons.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSender.php';

final class KonnekWebhooksTestMessage
{
    /** Sends the subscription's test message from this request, writing no delivery, and answers what to tell. */
    public static function sendFor(KonnekWebhookSubscription $subscription): string
    {
        $answer = (new KonnekWebhooksSender())->post(
            (string) $subscription->address,
            (string) $subscription->key_value,
            (string) $subscription->signing_secret,
            create_guid(),
            (string) json_encode(
                KonnekWebhooksPayload::test($subscription),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            )
        );

        return $answer['reason_code'] === null
            ? translate('LBL_TEST_ACCEPTED', 'KonnekWebhookSubscriptions')
            : KonnekWebhooksReasons::textOf($answer['reason_code'], $answer['status']);
    }
}
