<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';

final class KonnekWebhooksPurge
{
    private const GRACE_SECONDS = 60;

    private const KEEP_SENT_DAYS = 30;

    /**
     * A delivery still Waiting a minute after its send could no longer be answering is one whose process died. A sent
     * delivery is removed after 30 days, a failed one after the days the settings say.
     */
    public static function run(): void
    {
        $db = DBManagerFactory::getInstance();
        $oldest = gmdate('Y-m-d H:i:s', time() - KonnekWebhooksSettings::timeoutSeconds() - self::GRACE_SECONDS);
        $db->query(
            "UPDATE konnek_webhook_deliveries SET status = 'failed', reason_code = 'no_background'"
            . " WHERE deleted = 0 AND status = 'waiting' AND queued_at < " . $db->quoted($oldest)
        );
        $db->query(
            "DELETE FROM konnek_webhook_deliveries WHERE status = 'sent' AND sent_at < "
            . $db->quoted(self::daysAgo(self::KEEP_SENT_DAYS))
        );
        $db->query(
            "DELETE FROM konnek_webhook_deliveries WHERE status = 'failed' AND queued_at < "
            . $db->quoted(self::daysAgo(KonnekWebhooksSettings::keepFailedDays()))
        );
    }

    private static function daysAgo(int $days): string
    {
        return gmdate('Y-m-d H:i:s', time() - $days * 86400);
    }
}
