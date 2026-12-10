<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksSettings
{
    private const CATEGORY = 'konnek_webhooks';

    /** Each setting's default, smallest and largest value. */
    private const SETTINGS = [
        'timeout_seconds' => [10, 1, 60],
        'keep_failed_days' => [90, 1, 3650],
    ];

    /** How long a delivery waits for konnek to answer. */
    public static function timeoutSeconds(): int
    {
        return self::read('timeout_seconds');
    }

    /** How long a failed delivery is kept, and can be sent again. */
    public static function keepFailedDays(): int
    {
        return self::read('keep_failed_days');
    }

    /**
     * What is wrong with these entered values, by setting; nothing when each is a whole number in its range.
     *
     * @param array<array-key, mixed> $entered
     *
     * @return array<string, string>
     */
    public static function errors(array $entered): array
    {
        $errors = [];
        foreach (self::SETTINGS as $name => $bounds) {
            $value = self::entered($entered, $name);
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

    /**
     * Saves both values, which the caller has checked with errors().
     *
     * @param array<array-key, mixed> $entered
     */
    public static function save(array $entered): void
    {
        $admin = new Administration();
        foreach (array_keys(self::SETTINGS) as $name) {
            $admin->saveSetting(self::CATEGORY, $name, (string) (int) self::entered($entered, $name));
        }
    }

    /** @param array<array-key, mixed> $entered */
    private static function entered(array $entered, string $name): string
    {
        $value = $entered[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /** @param key-of<self::SETTINGS> $name */
    private static function read(string $name): int
    {
        $db = DBManagerFactory::getInstance();
        $value = $db->getOne(
            'SELECT value FROM config WHERE category = ' . $db->quoted(self::CATEGORY)
            . ' AND name = ' . $db->quoted($name)
        );

        return $value === false || $value === null ? self::SETTINGS[$name][0] : (int) $value;
    }
}
