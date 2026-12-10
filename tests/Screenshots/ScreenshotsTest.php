<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Screenshots;

use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Not a test of the add-on: the stack of the integration tests, without the add-on, for a browser to walk through
 * (tests/browser/screenshots.mjs). It installs the add-on in the Module Loader, uses it, and writes the PNG files
 * the README shows. Run by make-screenshots.sh; kept out of tests/Integration, which phpunit.xml runs.
 */
final class ScreenshotsTest extends TestCase
{
    private const IMAGE = 'konnek-webhook-addon-screenshots';

    public function testTheBrowserWalksThroughTheAddOnAndPhotographsIt(): void
    {
        $stack = Stack::withoutAddOn();
        // konnek as an administrator knows it: by a name, not by the address of a container.
        $stack->suiteCrm->knowHostAs('konnek.example', (string) parse_url($stack->konnek->url(''), PHP_URL_HOST));

        $out = dirname(__DIR__, 2) . '/docs/screenshots';
        is_dir($out) || mkdir($out, 0o777, true);
        $this->docker(['docker', 'build', '-q', '-t', self::IMAGE, __DIR__ . '/../browser']);
        $container = 'screenshots-' . bin2hex(random_bytes(4));
        $this->docker([
            'docker', 'create', '--name', $container, '--network', 'host',
            '-e', 'SUITECRM_URL=' . $stack->suiteCrm->url(),
            '-e', 'MOCKSERVER_URL=' . $stack->konnek->apiUrl(),
            '-e', 'ADDON_ZIP=' . basename(Stack::builtZip()),
            '-e', 'KONNEK_ADDRESS=http://konnek.example:' . parse_url($stack->konnek->url(''), PHP_URL_PORT) . '/hooks/konnek',
            self::IMAGE,
        ]);
        try {
            $this->docker(['docker', 'cp', Stack::builtZip(), "$container:/opt/screenshots/"]);
            $browser = $this->docker(['docker', 'start', '-a', $container], false);
            self::assertSame(0, $browser->getExitCode(), 'the browser did not get through the walk-through');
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
