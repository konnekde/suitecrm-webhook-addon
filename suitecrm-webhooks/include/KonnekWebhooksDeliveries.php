<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksDeliveries
{
    public static function markSent(string $deliveryId, int $httpStatus): void
    {
        $db = DBManagerFactory::getInstance();
        $db->query(
            "UPDATE konnek_webhook_deliveries SET status = 'sent', http_status = " . $httpStatus
            . ', sent_at = ' . $db->quoted(gmdate('Y-m-d H:i:s')) . ' WHERE id = ' . $db->quoted($deliveryId)
        );
    }

    public static function markFailed(string $deliveryId, string $reasonCode, int $httpStatus = 0): void
    {
        $db = DBManagerFactory::getInstance();
        $db->query(
            "UPDATE konnek_webhook_deliveries SET status = 'failed', reason_code = " . $db->quoted($reasonCode)
            . ', http_status = ' . $httpStatus . ' WHERE id = ' . $db->quoted($deliveryId)
        );
    }

    /**
     * Starts one detached process that sends these deliveries one after another; without exec() they fail at once.
     *
     * @param list<string> $deliveryIds
     */
    public static function sendInBackground(array $deliveryIds): void
    {
        if (!function_exists('exec')) {
            foreach ($deliveryIds as $deliveryId) {
                self::markFailed($deliveryId, 'no_background');
            }

            return;
        }
        $script = __DIR__ . '/send_delivery.php';
        exec(
            PHP_BINDIR . '/php ' . escapeshellarg($script) . ' '
            . implode(' ', array_map('escapeshellarg', $deliveryIds)) . ' > /dev/null 2>&1 &'
        );
    }

    /**
     * Sets the failed ones among these deliveries, of a subscription that still exists, back to Waiting, queued now,
     * and answers their ids, the oldest first.
     *
     * @param list<string> $deliveryIds
     *
     * @return list<string>
     */
    public static function requeue(array $deliveryIds): array
    {
        $db = DBManagerFactory::getInstance();
        $quoted = implode(',', array_map([$db, 'quoted'], $deliveryIds));
        $ids = self::failedIdsAmong(' AND d.id IN (' . $quoted . ')');
        if ($ids !== []) {
            $db->query(
                "UPDATE konnek_webhook_deliveries SET status = 'waiting', reason_code = '', http_status = 0,"
                . ' queued_at = ' . $db->quoted(gmdate('Y-m-d H:i:s'))
                . ' WHERE id IN (' . implode(',', array_map([$db, 'quoted'], $ids)) . ')'
            );
        }

        return $ids;
    }

    /**
     * The ids of the failed deliveries whose subscription still exists, oldest first.
     *
     * @return list<string>
     */
    public static function failedIds(): array
    {
        return self::failedIdsAmong('');
    }

    /** @return list<string> */
    private static function failedIdsAmong(string $condition): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query(
            'SELECT d.id FROM konnek_webhook_deliveries d'
            . ' JOIN konnek_webhook_subscriptions s ON s.id = d.subscription_id AND s.deleted = 0'
            . " WHERE d.deleted = 0 AND d.status = 'failed'" . $condition
            . ' ORDER BY d.date_entered ASC, d.queued_at ASC'
        );
        $ids = [];
        while ($row = $db->fetchByAssoc($result, false)) {
            $ids[] = (string) $row['id'];
        }

        return $ids;
    }

    public const PAGE_SIZE = 50;

    /**
     * One page of the deliveries as the list shows them, newest first; of one status and one event, where an empty one
     * stands for every one. It holds one row more than a page when a next page exists.
     *
     * @return list<array<string, string|null>>
     */
    public static function listed(string $status = '', string $event = '', int $page = 0): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query(
            'SELECT d.id, d.date_entered, d.module_name, d.event, d.record_id, d.record_name, d.status, d.reason_code,'
            . ' d.http_status, s.name AS subscription_name, (s.id IS NOT NULL) AS subscription_exists'
            . ' FROM konnek_webhook_deliveries d'
            . ' LEFT JOIN konnek_webhook_subscriptions s ON s.id = d.subscription_id AND s.deleted = 0'
            . ' WHERE d.deleted = 0' . ($status === '' ? '' : ' AND d.status = ' . $db->quoted($status))
            . ($event === '' ? '' : ' AND d.event = ' . $db->quoted($event))
            . ' ORDER BY d.date_entered DESC, d.queued_at DESC'
            . ' LIMIT ' . (self::PAGE_SIZE + 1) . ' OFFSET ' . ($page * self::PAGE_SIZE)
        );
        $rows = [];
        while ($row = $db->fetchByAssoc($result, false)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** How many failed deliveries a send again would take: those of a subscription that still exists. */
    public static function failedCount(): int
    {
        $db = DBManagerFactory::getInstance();
        $count = $db->getOne(
            'SELECT COUNT(*) FROM konnek_webhook_deliveries d'
            . ' JOIN konnek_webhook_subscriptions s ON s.id = d.subscription_id AND s.deleted = 0'
            . " WHERE d.deleted = 0 AND d.status = 'failed'"
        );
        if ($count === false) {
            throw new RuntimeException('cannot count the failed deliveries: ' . $db->lastDbError());
        }

        return (int) $count;
    }
}
