<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksSigner
{
    /** What konnek verifies: sha256= and the lower-case hex HMAC-SHA256 of the raw body. */
    public static function signature($rawBody, $secret)
    {
        return 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    }
}
