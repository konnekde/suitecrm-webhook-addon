<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use Testcontainers\Container\Container;
use Testcontainers\Container\MariaDBContainer;
use Testcontainers\Wait\WaitForLog;

/**
 * The system under test, started once per PHPUnit run: SuiteCRM with its MariaDB and a MockServer standing in for
 * konnek, on a network of their own. The add-on is installed once, as an administrator does it, in the Module Loader.
 * The containers go with the run: Docker removes them as they stop, and the shutdown function stops them.
 */
final class Stack
{
    private const MOCKSERVER_IMAGE = 'mockserver/mockserver:mockserver-5.15.0';
    private const DB_PASSWORD = 'suitecrm-root-password';
    private const DB_NAME = 'suitecrm';

    private static ?self $instance = null;

    private function __construct(public readonly SuiteCrm $suiteCrm, public readonly MockServer $konnek) {}

    public static function get(): self
    {
        return self::$instance ??= self::start(true);
    }

    /** The same stack with SuiteCRM installed but not the add-on: the screenshots install it in a browser. */
    public static function withoutAddOn(): self
    {
        return self::$instance ??= self::start(false);
    }

    /** A stack of its own, shared with no other test: for a test that changes which add-on version is installed. */
    public static function ownWithoutAddOn(): self
    {
        return self::start(false);
    }

    /** The zip run-integration-tests.sh built from the add-on in this checkout, named after the manifest's version. */
    public static function builtZip(): string
    {
        $zip = getenv('ADDON_ZIP');
        if ($zip === false || $zip === '') {
            throw new \RuntimeException('ADDON_ZIP is not set: run the tests with run-integration-tests.sh');
        }

        return dirname(__DIR__, 3) . '/' . $zip;
    }

    /** The settings script run-integration-tests.sh built, with the add-on's PHP at its end. */
    public static function builtSettingsScript(): string
    {
        $script = getenv('SETTINGS_SCRIPT');
        if ($script === false || $script === '') {
            throw new \RuntimeException('SETTINGS_SCRIPT is not set: run the tests with run-integration-tests.sh');
        }

        return dirname(__DIR__, 3) . '/' . $script;
    }

    private static function start(bool $installAddOn): self
    {
        $image = getenv('SUITECRM_TEST_IMAGE');
        if ($image === false || $image === '') {
            throw new \RuntimeException('SUITECRM_TEST_IMAGE is not set: run the tests with run-integration-tests.sh');
        }
        $network = 'suitecrm-addon-' . bin2hex(random_bytes(4));
        Docker::createNetwork($network);

        $db = MariaDBContainer::make('11.4', self::DB_PASSWORD)->withNetwork($network);
        $mockServer = Container::make(self::MOCKSERVER_IMAGE)
            ->withNetwork($network)
            ->withPort('0', '1080')
            ->withWait(new WaitForLog('started on port: 1080'));
        $suiteCrm = Container::make($image)
            ->withNetwork($network)
            ->withPort('0', '80')
            ->withWait(new WaitForLog('resuming normal operations'));

        register_shutdown_function(static function () use ($network, $db, $mockServer, $suiteCrm): void {
            foreach ([$suiteCrm, $mockServer, $db] as $container) {
                try {
                    $container->remove();
                } catch (\Throwable) {
                    // never started, or already gone
                }
            }
            Docker::removeNetwork($network);
        });

        // All three start side by side; the waits come after, so SuiteCRM boots while MariaDB initialises.
        $db->run(false);
        $mockServer->run(false);
        $suiteCrm->run(false);
        $db->wait();
        $mockServer->wait();
        $suiteCrm->wait();

        // SuiteCRM's installer and its legacy code do not run under MariaDB's default strict SQL mode.
        Docker::exec($db->getId(), ['mariadb', '-uroot', '-p' . self::DB_PASSWORD, '-e', "SET GLOBAL sql_mode=''"]);

        $crm = new SuiteCrm(
            $suiteCrm->getId(),
            $db->getId(),
            'http://127.0.0.1:' . Docker::hostPort($suiteCrm->getId(), 80),
            self::DB_PASSWORD,
            self::DB_NAME,
            Layout::underTest()
        );
        $crm->install($db->getAddress());
        if ($installAddOn) {
            $crm->installAddOn(self::builtZip());
        }

        return new self(
            $crm,
            new MockServer(
                'http://' . $mockServer->getAddress() . ':1080',
                Docker::hostPort($mockServer->getId(), 1080)
            )
        );
    }
}
