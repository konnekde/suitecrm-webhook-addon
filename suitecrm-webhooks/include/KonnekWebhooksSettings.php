<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksSettings
{
    private const CATEGORY = 'konnek_webhooks';

    /** Each setting's default, smallest and largest value. */
    private const SETTINGS = array(
        'timeout_seconds' => array(10, 1, 60),
        'keep_failed_days' => array(90, 1, 3650),
    );

    /** How long a delivery waits for konnek to answer. */
    public static function timeoutSeconds()
    {
        return self::read('timeout_seconds');
    }

    /** How long a failed delivery is kept, and can be sent again. */
    public static function keepFailedDays()
    {
        return self::read('keep_failed_days');
    }

    /** What is wrong with these entered values, by setting; nothing when each is a whole number in its range. */
    public static function errors(array $entered)
    {
        $errors = array();
        foreach (self::SETTINGS as $name => $bounds) {
            $value = trim((string) ($entered[$name] ?? ''));
            if (!ctype_digit($value) || (int) $value < $bounds[1] || (int) $value > $bounds[2]) {
                $errors[$name] = sprintf(
                    translate('LBL_SETTING_RANGE', 'KonnekWebhookSubscriptions'),
                    $bounds[1],
                    $bounds[2]
                );
            }
        }

        return $errors;
    }

    /** Saves both values, which the caller has checked with errors(). */
    public static function save(array $entered)
    {
        $admin = new Administration();
        foreach (array_keys(self::SETTINGS) as $name) {
            $admin->saveSetting(self::CATEGORY, $name, (int) trim($entered[$name]));
        }
    }

    private static function read($name)
    {
        $db = DBManagerFactory::getInstance();
        $value = $db->getOne(
            'SELECT value FROM config WHERE category = ' . $db->quoted(self::CATEGORY)
            . ' AND name = ' . $db->quoted($name)
        );

        return $value === false || $value === null ? self::SETTINGS[$name][0] : (int) $value;
    }
}
