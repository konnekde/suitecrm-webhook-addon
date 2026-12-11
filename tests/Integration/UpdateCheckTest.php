<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\MockServer;
use Konnek\WebhookAddon\Tests\Integration\Support\Page;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An administrator asks, on the Webhook settings screen, whether a newer version of the add-on was released, and is
 * offered the update. GitHub is a MockServer here; the stack's add-on is version 0.0.0.
 */
final class UpdateCheckTest extends WebhookTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->suiteCrm->takeReleasesFrom($this->konnek);
    }

    public function testTheSettingsShowTheInstalledVersionAndNoAnswerBeforeTheCheck(): void
    {
        $body = $this->suiteCrm->administrator()->legacyGet('module=KonnekWebhookSubscriptions&action=settings')['body'];

        self::assertSame('Installed version: 0.0.0', Page::textOf('installed_version', $body));
        self::assertSame('', Page::textOf('update_result', $body));
        self::assertSame([], $this->konnek->received(MockServer::LATEST_RELEASE), 'the screen alone does not ask GitHub');
    }

    #[DataProvider('latestReleases')]
    public function testCheckingForUpdatesTellsWhetherANewerVersionCameOut(string $version, string $expected): void
    {
        $this->konnek->servesRelease($version);

        self::assertSame($expected, Page::textOf('update_result', $this->checkForUpdates()));
    }

    /** @return array<string, array{string, string}> */
    public static function latestReleases(): array
    {
        return [
            'a newer version' => ['0.1.0', 'Version 0.1.0 is available. What is new'],
            'the installed version' => ['0.0.0', 'You have the latest version.'],
        ];
    }

    public function testANewerVersionLinksToItsReleaseNotes(): void
    {
        $this->konnek->servesRelease('0.1.0');

        preg_match_all('~<a id="update_notes" href="([^"]*)"~', $this->checkForUpdates(), $link);

        self::assertSame(['https://github.com/konnekde/suitecrm-webhook-addon/releases/tag/v0.1.0'], $link[1]);
    }

    #[DataProvider('newerVersions')]
    public function testANewerVersionIsOfferedAndAMajorOneOnlyAfterAWarning(string $version, ?string $warning): void
    {
        $this->konnek->servesRelease($version);

        $body = $this->checkForUpdates();

        self::assertSame("Update to $version", Page::textOf('update', $body));
        preg_match_all('~<input type="hidden" name="version" value="([^"]*)">~', $body, $offered);
        self::assertSame([$version], $offered[1]);
        preg_match_all('~id="update"[^>]* onclick="return confirm\(([^"]*)\)"~', $body, $ask);
        self::assertSame($warning === null ? [] : [$warning], array_map(
            static fn(string $json): mixed => json_decode(html_entity_decode($json, ENT_QUOTES), true),
            $ask[1]
        ));
    }

    /** @return array<string, array{string, string|null}> */
    public static function newerVersions(): array
    {
        return [
            'a newer minor version' => ['0.1.0', null],
            'a newer major version' => ['1.0.0', 'Version 1.0.0 is a major update and may change how the add-on works. Read what is new first. Update now?'],
        ];
    }

    #[DataProvider('failedChecks')]
    public function testACheckThatGetsNoReleaseSaysSo(int $status, string $answer): void
    {
        $this->konnek->answersGetWith(MockServer::LATEST_RELEASE, $status, $answer);

        self::assertSame(
            'Could not ask GitHub for the latest version. Check that this server can reach api.github.com.',
            Page::textOf('update_result', $this->checkForUpdates())
        );
    }

    /** @return array<string, array{int, string}> */
    public static function failedChecks(): array
    {
        return [
            'GitHub answers 500' => [500, ''],
            'the answer is no release' => [200, '{"message": "Not Found"}'],
            'the answer is no JSON' => [200, '<html>'],
        ];
    }

    #[DataProvider('actions')]
    public function testAUserWhoIsNoAdministratorCannotCheckOrUpdate(string $action): void
    {
        $this->suiteCrm->createUser('mia', 'Mia-password-1');

        $body = $this->suiteCrm->signedInAs('mia', 'Mia-password-1')
            ->legacyPost(['module' => 'KonnekWebhookSubscriptions', 'action' => $action, 'version' => '0.1.0'])['body'];

        self::assertStringContainsString('Unauthorized access to administration.', $body);
        self::assertSame([], $this->konnek->received(MockServer::LATEST_RELEASE));
    }

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return [
            'check for updates' => ['check_update'],
            'update' => ['update'],
        ];
    }

    private function checkForUpdates(): string
    {
        return $this->suiteCrm->administrator()
            ->legacyPost(['module' => 'KonnekWebhookSubscriptions', 'action' => 'check_update'])['body'];
    }
}
