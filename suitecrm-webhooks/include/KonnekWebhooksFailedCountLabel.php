<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';

/**
 * SuiteCRM 8's Admin page prints a card's title from its language strings and drops the link's own "additional_label",
 * so the failed count has to be in the title's text. Each language string is cached three times, so a page load that
 * finds another count than the last one rewrites the title and clears all three.
 */
final class KonnekWebhooksFailedCountLabel
{
    /** Not the settings' category: what that holds is what the administrator saved, and nothing else. */
    private const CATEGORY = 'konnek_webhooks_label';

    private const NAME = 'failed_count_labelled_for';

    private const DIRECTORY = 'custom/Extension/modules/Administration/Ext/Language/';

    /** SuiteCRM's logic hook after_entry_point, which every page, API call and background send passes. */
    public function afterEntryPoint(): void
    {
        try {
            $this->refresh();
        } catch (Throwable $e) {
            // Whatever went wrong, the page it rides on must still load.
            /** @var LoggerManager $log */
            $log = $GLOBALS['log'];
            $log->fatal('konnek webhooks: cannot refresh the failed count in Admin: ' . $e->getMessage());
        }
    }

    private function refresh(): void
    {
        $failed = KonnekWebhooksDeliveries::failedCount();
        $languages = self::languages();
        $labelledFor = $failed . ':' . implode(',', $languages);
        if ($labelledFor === self::labelledFor()) {
            return;
        }
        foreach ($languages as $language) {
            self::write($language, $failed);
            LanguageManager::clearLanguageCache('Administration', $language);
            self::clearCacheOfSuiteCrm8($language);
        }
        (new Administration())->saveSetting(self::CATEGORY, self::NAME, $labelledFor);
    }

    /** SuiteCRM 8's own screens cache the strings once more; SuiteCRM 7 has neither those screens nor this class. */
    private static function clearCacheOfSuiteCrm8(string $language): void
    {
        if (!file_exists('include/portability/Services/Cache/CacheManager.php')) {
            return;
        }
        require_once 'include/portability/Services/Cache/CacheManager.php';
        (new CacheManager())->markAsNeedsUpdate('app-metadata-language-strings-' . $language);
    }

    /** Takes the count out of every language's title: the Module Loader rebuilds the strings without it. */
    public static function removeAll(): void
    {
        $files = glob(self::DIRECTORY . self::file('*'));
        array_map('unlink', $files === false ? [] : $files);
        $db = DBManagerFactory::getInstance();
        $db->query(
            'DELETE FROM config WHERE category = ' . $db->quoted(self::CATEGORY)
            . ' AND name = ' . $db->quoted(self::NAME)
        );
    }

    /** The installed languages the add-on has texts for. */
    /** @return list<string> */
    private static function languages(): array
    {
        /** @var array{languages: array<string, string>} $config */
        $config = $GLOBALS['sugar_config'];
        $languages = array_filter(
            array_keys($config['languages']),
            fn(string $language): bool => file_exists(self::DIRECTORY . $language . '.konnek_webhooks.php')
        );
        sort($languages);

        return $languages;
    }

    private static function write(string $language, int $failed): void
    {
        $file = self::DIRECTORY . self::file($language);
        if ($failed === 0) {
            if (file_exists($file)) {
                unlink($file);
            }

            return;
        }
        $written = file_put_contents(
            $file,
            "<?php\nif (!defined('sugarEntry') || !sugarEntry) {\n    die('Not A Valid Entry Point');\n}\n\n"
            . "\$mod_strings['LBL_KONNEK_WEBHOOK_DELIVERIES_TITLE'] .= ' ' . "
            . "sprintf(\$mod_strings['LBL_KONNEK_WEBHOOK_FAILED_COUNT'], $failed);\n"
        );
        if ($written === false) {
            throw new RuntimeException('cannot write ' . $file);
        }
    }

    /** The "_override" prefix makes SuiteCRM merge the file after the add-on's own texts, whose title it extends. */
    private static function file(string $language): string
    {
        return '_override_' . $language . '.konnek_webhooks_count.php';
    }

    private static function labelledFor(): string|false|null
    {
        $db = DBManagerFactory::getInstance();

        return $db->getOne(
            'SELECT value FROM config WHERE category = ' . $db->quoted(self::CATEGORY)
            . ' AND name = ' . $db->quoted(self::NAME)
        );
    }
}
