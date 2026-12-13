<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Screenshots;

use Konnek\WebhookAddon\Tests\Integration\Support\AddOnZip;
use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use Konnek\WebhookAddon\Tests\Integration\Support\SuiteCrm;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Not a test of the add-on: the stack of the integration tests, without the add-on, for a browser to walk through
 * (tests/browser/screenshots.mjs). It installs the add-on in the Module Loader, uses it, and writes the PNG files
 * the README shows. Run by make-screenshots.sh; kept out of tests/Integration, which phpunit.xml runs.
 *
 * The browser walks in three runs, one phase each: the walk-through up to the update; the pictures of the move to a
 * new SuiteCRM, whose terminal text this test makes by running konnek-webhooks-settings.sh for real between the
 * runs; and the removal of the add-on, which has to wait until the export is done.
 */
final class ScreenshotsTest extends TestCase
{
    private const IMAGE = 'konnek-webhook-addon-screenshots';
    // What an administrator types: a container named suitecrm, not the id Docker gave it.
    private const CONTAINER_NAME = 'suitecrm';
    private const SCRIPT_NAME = 'konnek-webhooks-settings.sh';
    private const BACKUP_FILE = 'subscriptions.json';

    /** @var array<string, string> */
    private array $browserEnvironment = [];

    public function testTheBrowserWalksThroughTheAddOnAndPhotographsIt(): void
    {
        $stack = Stack::withoutAddOn();
        // konnek as an administrator knows it: by a name, not by the address of a container.
        $stack->suiteCrm->knowHostAs('konnek.example', (string) parse_url($stack->konnek->url(''), PHP_URL_HOST));
        $konnekHostAndPort = 'konnek.example:' . parse_url($stack->konnek->url(''), PHP_URL_PORT);
        $updateZip = AddOnZip::builtAs('0.0.1');
        $this->browserEnvironment = [
            'MOCKSERVER_URL' => $stack->konnek->apiUrl(),
            'ADDON_ZIP' => basename(Stack::builtZip()),
            'ADDON_UPDATE_ZIP' => basename($updateZip),
            'KONNEK_ADDRESS' => "http://$konnekHostAndPort/hooks/konnek",
        ];

        $out = dirname(__DIR__, 2) . '/docs/screenshots';
        $this->buildBrowser();

        $this->browse('walk', $stack->suiteCrm, $out, [Stack::builtZip() => '', $updateZip => '']);

        ['terminals' => $terminals, 'newSuiteCrm' => $newSuiteCrm] = $this->moveSubscriptionsToANewSuiteCrm($stack->suiteCrm, $konnekHostAndPort);
        $this->browse('backup', $newSuiteCrm, $out, [$terminals => 'terminal']);
        $this->browse('uninstall', $stack->suiteCrm, $out);
    }

    /** The pictures of docs/INSTALL_SUITECRM_7.md: run with --suitecrm-7, which starts a SuiteCRM 7.15. */
    public function testTheBrowserInstallsTheAddOnInSuiteCrm7AndPhotographsIt(): void
    {
        $this->buildBrowser();

        $this->browserEnvironment = ['ADDON_ZIP' => basename(Stack::builtZip())];
        $this->browse(
            'suitecrm-7',
            Stack::withoutAddOn()->suiteCrm,
            dirname(__DIR__, 2) . '/docs/screenshots/suitecrm-7',
            [Stack::builtZip() => '']
        );
    }

    private function buildBrowser(): void
    {
        $this->docker(['docker', 'build', '-q', '-t', self::IMAGE, __DIR__ . '/../browser']);
    }

    /**
     * Exports the subscriptions with the script of the release, installs the add-on in a second SuiteCRM and imports
     * them there twice, as an administrator does on the server. Answers the second SuiteCRM and the folder with the
     * text the terminals showed.
     *
     * @return array{terminals: string, newSuiteCrm: SuiteCrm}
     */
    private function moveSubscriptionsToANewSuiteCrm(SuiteCrm $old, string $konnekHostAndPort): array
    {
        // A second subscription, so that the import has more than one to create and to skip.
        $old->createSubscription(
            'New contacts',
            'Contacts',
            ['created', 'updated'],
            "http://$konnekHostAndPort/hooks/contacts",
            'demo-key-for-the-screenshots',
            'demo-signing-secret-for-the-screenshots'
        );
        $new = Stack::ownWithoutAddOn()->suiteCrm;
        $new->installAddOn(Stack::builtZip());

        $folder = sys_get_temp_dir() . '/backup-' . bin2hex(random_bytes(4));
        mkdir("$folder/terminal", 0o700, true);
        $export = $this->settingsScript('export', $old, $folder);
        $masked = (string) preg_replace(
            '/^(\s*"(?:key|signing_secret)": ")[^"]*(",?)$/m',
            '${1}••••••••${2}',
            (string) file_get_contents("$folder/" . self::BACKUP_FILE)
        );
        self::assertStringNotContainsString('demo-', $masked, 'the picture shows no key or signing secret');
        self::assertStringContainsString('"New contacts"', $masked, 'the file holds the second subscription');
        file_put_contents(
            "$folder/terminal/export.txt",
            $export . '$ cat ' . self::BACKUP_FILE . "\n# The key and signing secret values are hidden in this picture.\n" . $masked
        );
        $first = $this->settingsScript('import', $new, $folder);
        $again = $this->settingsScript('import', $new, $folder);
        self::assertStringContainsString('created 2, skipped 0', $first);
        self::assertStringContainsString('created 0, skipped 2', $again);
        file_put_contents("$folder/terminal/import.txt", $first . $again);

        return ['terminals' => "$folder/terminal", 'newSuiteCrm' => $new];
    }

    /**
     * Runs the settings script against a container, in a folder of its own so that the file name is the one typed.
     * Answers the terminal's text: the command as an administrator types it, then everything it printed in the order
     * it printed it. Nothing of this machine is in it: no container id, no folder.
     */
    private function settingsScript(string $command, SuiteCrm $suiteCrm, string $folder): string
    {
        $process = new Process(
            ['bash', Stack::builtSettingsScript(), $command, self::BACKUP_FILE, '--container', $suiteCrm->containerId()],
            $folder
        );
        $process->setTimeout(120);
        $printed = '';
        $process->run(static function (string $type, string $output) use (&$printed): void {
            $printed .= $output;
        });
        self::assertSame(0, $process->getExitCode(), $printed);
        foreach ([$suiteCrm->containerId(), $folder] as $notForThePicture) {
            self::assertStringNotContainsString($notForThePicture, $printed);
        }

        return sprintf("$ bash %s %s %s --container %s\n", self::SCRIPT_NAME, $command, self::BACKUP_FILE, self::CONTAINER_NAME) . $printed;
    }

    /**
     * One run of the browser: the phase of screenshots.mjs against this SuiteCRM. $copyIn maps a file or folder of this
     * machine to the folder of the browser container it goes to (relative to /opt/screenshots).
     *
     * @param array<string, string> $copyIn
     */
    private function browse(string $phase, SuiteCrm $suiteCrm, string $out, array $copyIn = []): void
    {
        $container = 'screenshots-' . bin2hex(random_bytes(4));
        $environment = ['PHASE' => $phase, 'SUITECRM_URL' => $suiteCrm->url()] + $this->browserEnvironment;
        $create = ['docker', 'create', '--name', $container, '--network', 'host'];
        foreach ($environment as $name => $value) {
            array_push($create, '-e', "$name=$value");
        }
        $this->docker([...$create, self::IMAGE]);
        try {
            foreach ($copyIn as $source => $to) {
                $this->docker(['docker', 'cp', is_dir($source) ? "$source/." : $source, "$container:/opt/screenshots/$to"]);
            }
            $browser = $this->docker(['docker', 'start', '-a', $container], false);
            self::assertSame(0, $browser->getExitCode(), "the browser did not get through the $phase phase");
            $this->docker(['docker', 'cp', "$container:/opt/screenshots/out/.", $out]);
        } finally {
            (new Process(['docker', 'rm', '-f', $container]))->run();
        }
    }

    /** @param list<string> $command */
    private function docker(array $command, bool $mustSucceed = true): Process
    {
        $process = new Process($command);
        $process->setTimeout(900);
        $process->run(static function (string $type, string $output): void {
            fwrite(STDERR, $output);
        });
        if ($mustSucceed && !$process->isSuccessful()) {
            self::fail(implode(' ', $command) . " failed:\n" . $process->getErrorOutput());
        }

        return $process;
    }
}
