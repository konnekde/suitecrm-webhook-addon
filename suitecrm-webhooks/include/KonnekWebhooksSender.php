<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSigner.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksKeyRenewal.php';

final class KonnekWebhooksSender
{
    /** Posts the stored message to the subscription's address, signed with its current key and secret. */
    public function send(string $deliveryId): void
    {
        $db = DBManagerFactory::getInstance();
        $delivery = $db->fetchByAssoc(
            $db->query(
                'SELECT subscription_id, delivery_uuid, body FROM konnek_webhook_deliveries'
                . ' WHERE deleted = 0 AND id = ' . $db->quoted($deliveryId)
            ),
            false
        );
        if ($delivery === false) {
            return;
        }
        $subscription = BeanFactory::getBean('KonnekWebhookSubscriptions', $delivery['subscription_id']);
        if (!$subscription instanceof KonnekWebhookSubscription) {
            KonnekWebhooksDeliveries::markFailed($deliveryId, 'unreachable');

            return;
        }

        $answer = $this->post(
            (string) $subscription->address,
            (string) $subscription->key_value,
            (string) $subscription->signing_secret,
            (string) $delivery['delivery_uuid'],
            (string) $delivery['body']
        );

        if ($answer['reason_code'] !== null) {
            KonnekWebhooksDeliveries::markFailed($deliveryId, $answer['reason_code'], $answer['status']);

            return;
        }
        KonnekWebhooksDeliveries::markSent($deliveryId, $answer['status']);
        if ($answer['renewal_due']) {
            KonnekWebhooksKeyRenewal::renew($subscription);
        }
    }

    /**
     * Posts the message, signed, to the address and answers the HTTP status konnek answered (0 for none), the reason
     * code of a failure (null when konnek took the message) and whether konnek asked for new keys.
     *
     * @return array{status: int, reason_code: ?string, renewal_due: bool}
     */
    public function post(string $address, string $key, string $secret, string $deliveryUuid, string $body): array
    {
        $request = curl_init($address);
        if ($request === false) {
            throw new RuntimeException('cannot start a request to konnek');
        }
        curl_setopt($request, CURLOPT_POST, true);
        curl_setopt($request, CURLOPT_POSTFIELDS, $body);
        curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($request, CURLOPT_TIMEOUT, KonnekWebhooksSettings::timeoutSeconds());
        curl_setopt($request, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
            'Konnek-Signature: ' . KonnekWebhooksSigner::signature($body, $secret),
            'Konnek-Delivery-Id: ' . $deliveryUuid,
        ]);
        $renewalDue = false;
        curl_setopt($request, CURLOPT_HEADERFUNCTION, function (CurlHandle $curl, string $header) use (&$renewalDue): int {
            if (strtolower(trim($header)) === 'konnek-key-renew: due') {
                $renewalDue = true;
            }

            return strlen($header);
        });
        curl_exec($request);

        $status = curl_getinfo($request, CURLINFO_HTTP_CODE);
        $timedOut = curl_errno($request) === CURLE_OPERATION_TIMEDOUT;

        return [
            'status' => $status,
            'reason_code' => $status >= 200 && $status < 300 ? null : self::reasonFor($status, $timedOut),
            'renewal_due' => $renewalDue,
        ];
    }

    private static function reasonFor(int $status, bool $timedOut): string
    {
        if ($timedOut) {
            return 'timeout';
        }
        switch ($status) {
            case 401:
                return 'refused';
            case 413:
                return 'too_large';
            case 422:
                return 'unprocessable';
            case 429:
                return 'too_many';
            case 0:
            case 404:
                return 'unreachable';
            default:
                return 'error';
        }
    }
}
