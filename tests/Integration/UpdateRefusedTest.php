<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\Page;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An update the add-on must not install: it says why and leaves the installed version (0.0.0 on the stack) in place.
 * GitHub is a MockServer here; the administrator clicked Update to 0.1.0.
 */
final class UpdateRefusedTest extends WebhookTestCase
{
    private const ZIP = 'the zip of 0.1.0';

    protected function setUp(): void
    {
        parent::setUp();
        $this->suiteCrm->takeReleasesFrom($this->konnek);
    }

    #[DataProvider('refusedUpdates')]
    public function testAnUpdateThatCannotBeTrustedChangesNothing(
        string $latest,
        string $clicked,
        ?string $zip,
        ?string $checksum,
        string $expected,
    ): void {
        $this->konnek->servesRelease($latest, $zip, $checksum);

        $body = $this->suiteCrm->administrator()
            ->legacyPost(['module' => 'KonnekWebhookSubscriptions', 'action' => 'update', 'version' => $clicked])['body'];

        self::assertSame($expected, Page::textOf('update_result', $body));
        self::assertSame('0.0.0', $this->suiteCrm->installedVersions());
    }

    /** @return array<string, array{string, string, string|null, string|null, string}> */
    public static function refusedUpdates(): array
    {
        $checksum = hash('sha256', self::ZIP) . '  suitecrm-webhooks-0.1.0.zip';
        $mismatch = 'The downloaded update does not match its checksum. Nothing was changed.';
        $notDownloaded = 'The update could not be downloaded from GitHub. Nothing was changed.';

        return [
            'the zip is not the one the checksum is of' => ['0.1.0', '0.1.0', 'another zip', $checksum, $mismatch],
            'the checksum file holds no checksum' => ['0.1.0', '0.1.0', self::ZIP, 'not found', $mismatch],
            'the release has no zip' => ['0.1.0', '0.1.0', null, $checksum, $notDownloaded],
            'the release has no checksum file' => ['0.1.0', '0.1.0', self::ZIP, null, $notDownloaded],
            'another version is the latest now' => ['0.2.0', '0.1.0', self::ZIP, $checksum, 'Version 0.1.0 is no longer the latest. Check for updates again. Nothing was changed.'],
            'the installed version is the latest' => ['0.0.0', '0.0.0', self::ZIP, $checksum, 'You have the latest version.'],
        ];
    }
}
