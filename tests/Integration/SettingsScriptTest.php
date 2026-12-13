<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use GuzzleHttp\Client;
use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Scenario: an administrator whose installed add-on is version 1.0.0, which has no export of its own, copies the
 * subscriptions to a SuiteCRM with the current add-on using konnek-webhooks-settings.sh, from a machine with Docker.
 */
final class SettingsScriptTest extends WebhookTestCase
{
    private const RELEASE_1_0_0 = 'https://github.com/konnekde/suitecrm-webhook-addon/releases/download/v1.0.0/suitecrm-webhooks.zip';
    private const RELEASE_1_0_0_SHA256 = '9f30fb16f1fcc2852197667326ea3e49fe30f8ef231ea2ec901c21eb25dbb816';

    private string $file = '';

    protected function tearDown(): void
    {
        if ($this->file !== '') {
            @unlink($this->file);
        }
        parent::tearDown();
    }

    /** Version 1.0.0 installs in SuiteCRM 8 only. */
    #[Group('suitecrm-8')]
    public function testSubscriptionsOfAnInstalledVersion100MoveToTheCurrentAddOnAndSendSigned(): void
    {
        $old = Stack::ownWithoutAddOn()->suiteCrm;
        $this->file = sys_get_temp_dir() . '/' . bin2hex(random_bytes(4)) . '.json';

        $withoutAddOn = $this->settingsScript('export', $this->file, $old->containerId());
        self::assertSame(1, $withoutAddOn['code']);
        self::assertStringContainsString('the konnek webhooks add-on is not installed', $withoutAddOn['error']);
        self::assertFileDoesNotExist($this->file);

        $old->installAddOn($this->releaseZip());
        $old->createSubscription('New Leads', 'Leads', ['created'], $this->konnek->url(self::PATH), self::KEY, self::SECRET);
        $exported = $this->settingsScript('export', $this->file, $old->containerId());
        self::assertSame(0, $exported['code'], $exported['error']);
        self::assertSame('600', substr(sprintf('%o', fileperms($this->file)), -3));
        self::assertSame('', $old->leftByTheSettingsScript(), 'nothing left in the SuiteCRM that was exported from');

        $imported = $this->settingsScript('import', $this->file, $this->suiteCrm->containerId());
        self::assertSame(['code' => 0, 'output' => "created 1, skipped 0\n"], ['code' => $imported['code'], 'output' => $imported['output']], $imported['error']);
        self::assertSame('', $this->suiteCrm->leftByTheSettingsScript(), 'nothing left in the SuiteCRM that was imported into');

        $this->konnek->answersPostWith(self::PATH, 200);
        $leadId = $this->suiteCrm->createLead('Berg');
        self::assertSame('sent', $this->suiteCrm->awaitDelivery($leadId)['status']);
        [$request] = $this->konnek->received(self::PATH);
        self::assertSame('Bearer ' . self::KEY, $request['headers']['authorization']);
        $this->assertSignedWith($request, self::SECRET);
    }

    public function testAnExportedSubscriptionIsImportedAgainAfterItWasLost(): void
    {
        $this->file = sys_get_temp_dir() . '/' . bin2hex(random_bytes(4)) . '.json';
        $this->subscribeTo('Leads', ['created']);

        $exported = $this->settingsScript('export', $this->file, $this->suiteCrm->containerId());
        $this->suiteCrm->sql('DELETE FROM konnek_webhook_subscriptions');
        $imported = $this->settingsScript('import', $this->file, $this->suiteCrm->containerId());

        self::assertSame(0, $exported['code'], $exported['error']);
        self::assertSame(['code' => 0, 'output' => "created 1, skipped 0\n", 'error' => ''], $imported);
        self::assertSame('', $this->suiteCrm->leftByTheSettingsScript());
    }

    public function testAFailingImportLeavesNothingInSuiteCrm(): void
    {
        $this->file = sys_get_temp_dir() . '/' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($this->file, '{"format_version":2,"subscriptions":[]}');

        $run = $this->settingsScript('import', $this->file, $this->suiteCrm->containerId());

        self::assertSame(
            ['code' => 1, 'error' => "unknown format_version (2): this add-on reads format_version 1\n"],
            ['code' => $run['code'], 'error' => $run['error']]
        );
        self::assertSame('', $this->suiteCrm->leftByTheSettingsScript());
    }

    /** @return array{code: int, output: string, error: string} */
    private function settingsScript(string $command, string $file, string $container): array
    {
        $process = new Process(['bash', Stack::builtSettingsScript(), $command, $file, '--container', $container]);
        $process->setTimeout(120);
        $process->run();

        return ['code' => (int) $process->getExitCode(), 'output' => $process->getOutput(), 'error' => $process->getErrorOutput()];
    }

    /** GitHub answers 503 now and then; the file is the same on the next try. */
    private function download(string $url, string $to): void
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                (new Client())->get($url, ['sink' => $to]);

                return;
            } catch (\GuzzleHttp\Exception\ServerException $e) {
                $attempt < 4 || throw $e;
                sleep(3);
            }
        }
    }

    /** The v1.0.0 release zip, downloaded once into target/ and checked: that version never changes. */
    private function releaseZip(): string
    {
        $zip = dirname(__DIR__, 2) . '/target/release-1.0.0/suitecrm-webhooks.zip';
        if (!is_file($zip) || hash_file('sha256', $zip) !== self::RELEASE_1_0_0_SHA256) {
            is_dir(dirname($zip)) || mkdir(dirname($zip), 0o777, true);
            $this->download(self::RELEASE_1_0_0, $zip);
        }
        self::assertSame(self::RELEASE_1_0_0_SHA256, hash_file('sha256', $zip), 'the downloaded v1.0.0 release zip');

        return $zip;
    }
}
