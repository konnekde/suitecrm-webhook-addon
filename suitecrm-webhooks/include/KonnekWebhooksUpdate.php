<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/** Which version of the add-on is installed, and which one GitHub released last. */
final class KonnekWebhooksUpdate
{
    private const LATEST = 'https://api.github.com/repos/konnekde/suitecrm-webhook-addon/releases/latest';
    private const TIMEOUT_SECONDS = 30;

    /** The version the Module Loader installed; '' when it did not (the files were copied in by hand). */
    public static function installedVersion(): string
    {
        $db = DBManagerFactory::getInstance();
        $version = $db->getOne(
            "SELECT version FROM upgrade_history WHERE id_name = 'konnek_webhooks' AND status = 'installed'"
            . ' ORDER BY date_entered DESC'
        );

        return is_string($version) ? $version : '';
    }

    /**
     * The latest release: its version, the address of its release notes and of its files by name; null when GitHub
     * did not answer with one.
     *
     * @return array{version: string, notes: string, files: array<string, string>}|null
     */
    public static function latest(): ?array
    {
        $release = json_decode((string) self::get(self::releasesUrl()), true);
        if (!is_array($release)) {
            return null;
        }
        $tag = $release['tag_name'] ?? null;
        $notes = $release['html_url'] ?? null;
        if (!is_string($tag) || preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $version) !== 1
            || !is_string($notes) || !str_starts_with($notes, 'https://github.com/')) {
            return null;
        }

        return ['version' => $version[1], 'notes' => $notes, 'files' => self::files($release['assets'] ?? null)];
    }

    public static function isNewer(string $version): bool
    {
        return version_compare($version, self::installedVersion(), '>');
    }

    /** Whether going to this version changes the first number of the installed one, which may break something. */
    public static function isMajor(string $version): bool
    {
        return explode('.', $version)[0] !== explode('.', self::installedVersion())[0];
    }

    /**
     * Installs the version the administrator clicked, if it is still the latest release and newer than the installed
     * one, and its zip matches the checksum the release publishes. Answers how it went: updated, check_failed, changed,
     * up_to_date, download_failed or checksum.
     */
    public static function update(string $clicked): string
    {
        $latest = self::latest();
        if ($latest === null) {
            return 'check_failed';
        }
        if ($latest['version'] !== $clicked) {
            return 'changed';
        }
        if (!self::isNewer($clicked)) {
            return 'up_to_date';
        }
        $zipName = "suitecrm-webhooks-$clicked.zip";
        $zip = self::get($latest['files'][$zipName] ?? '');
        $checksum = self::get($latest['files']["$zipName.sha256"] ?? '');
        if ($zip === null || $checksum === null) {
            return 'download_failed';
        }
        if (preg_match('/^([0-9a-f]{64})\s/i', $checksum, $expected) !== 1
            || !hash_equals(strtolower($expected[1]), hash('sha256', $zip))) {
            return 'checksum';
        }
        self::install($zipName, $zip);

        return 'updated';
    }

    /**
     * What the Module Loader does with a newer zip of an installed package: install it over the old version, which
     * keeps the add-on's tables, and keep one record of the package, so that it can still be uninstalled.
     */
    private static function install(string $zipName, string $zip): void
    {
        require_once 'ModuleInstall/PackageManager/PackageManager.php';
        $db = DBManagerFactory::getInstance();
        $previous = $db->fetchByAssoc($db->query(
            "SELECT id, filename FROM upgrade_history WHERE id_name = 'konnek_webhooks' AND status = 'installed'"
        ), false);
        $folder = sys_get_temp_dir() . '/konnek_webhooks_update_' . bin2hex(random_bytes(8));
        mkdir($folder, 0o700);
        file_put_contents("$folder/$zipName", $zip);
        $manager = new PackageManager();
        $manager->performSetup("$folder/$zipName", 'module', false);
        unlink("$folder/$zipName");
        rmdir($folder);
        $manager->performInstall(self::uploadDir() . "/upgrades/module/$zipName");
        if (is_array($previous)) {
            $db->query('DELETE FROM upgrade_history WHERE id = ' . $db->quoted((string) $previous['id']));
            if (is_file((string) $previous['filename'])) {
                unlink((string) $previous['filename']);
            }
        }
    }

    /** SuiteCRM's upload folder, where the Module Loader keeps the zips it installed. */
    private static function uploadDir(): string
    {
        /** @var array<string, mixed> $config */
        $config = $GLOBALS['sugar_config'];
        $dir = $config['upload_dir'] ?? '';

        return is_string($dir) && $dir !== '' ? rtrim($dir, '/\\') : 'upload';
    }

    /**
     * The download address of each file of a release, by its name.
     *
     * @return array<string, string>
     */
    private static function files(mixed $assets): array
    {
        $urls = array_column(is_array($assets) ? array_filter($assets, 'is_array') : [], 'browser_download_url', 'name');

        return array_filter($urls, static fn(mixed $url, int|string $name): bool => is_string($url) && is_string($name), ARRAY_FILTER_USE_BOTH);
    }

    /** Where the latest release is asked for: GitHub, unless the config table names another address (tests do). */
    private static function releasesUrl(): string
    {
        $db = DBManagerFactory::getInstance();
        $url = $db->getOne("SELECT value FROM config WHERE category = 'konnek_webhooks' AND name = 'releases_url'");

        return is_string($url) && $url !== '' ? $url : self::LATEST;
    }

    /** The body of a 200 answer to a GET of this address, after redirects; null for anything else. */
    private static function get(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        $request = curl_init($url);
        if ($request === false) {
            throw new RuntimeException('cannot start a request to GitHub');
        }
        curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($request, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($request, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($request, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($request, CURLOPT_TIMEOUT, self::TIMEOUT_SECONDS);
        curl_setopt($request, CURLOPT_HTTPHEADER, ['Accept: application/vnd.github+json', 'User-Agent: konnek-webhooks']);
        $answer = curl_exec($request);

        return is_string($answer) && curl_getinfo($request, CURLINFO_HTTP_CODE) === 200 ? $answer : null;
    }
}
