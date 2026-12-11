<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\AddOnZip;
use Konnek\WebhookAddon\Tests\Integration\Support\Page;
use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Scenario: an administrator clicks Update on the Webhook settings screen, and SuiteCRM installs GitHub's latest
 * release over the installed version, as the Module Loader would. GitHub is a MockServer here. It runs on a stack of
 * its own, because it changes which version is installed.
 */
final class UpdateTest extends TestCase
{
    private const PACKAGE_NAME = 'konnek webhooks';
    private const PATH = '/hooks/konnek';

    public function testUpdatingInstallsTheLatestReleaseAndKeepsTheSubscriptionsAndTheAddOnUninstallable(): void
    {
        $stack = Stack::ownWithoutAddOn();
        $suiteCrm = $stack->suiteCrm;
        $stack->konnek->answersPostWith(self::PATH, 200);
        $suiteCrm->installAddOn(AddOnZip::builtAs('1.0.0'));
        $subscriptionId = $suiteCrm->createSubscription('New Leads', 'Leads', ['created'], $stack->konnek->url(self::PATH), 'test-key', 'test-signing-secret');
        $zip = (string) file_get_contents(AddOnZip::builtAs('1.0.1'));
        $stack->konnek->servesRelease('1.0.1', $zip, hash('sha256', $zip) . '  suitecrm-webhooks-1.0.1.zip');
        $suiteCrm->takeReleasesFrom($stack->konnek);

        $body = $suiteCrm->administrator()
            ->legacyPost(['module' => 'KonnekWebhookSubscriptions', 'action' => 'update', 'version' => '1.0.1'])['body'];

        self::assertSame('Updated to 1.0.1.', Page::textOf('update_result', $body));
        self::assertSame('Installed version: 1.0.1', Page::textOf('installed_version', $body));
        self::assertSame('1.0.1', $suiteCrm->installedVersions(), 'the newer version took the older one\'s place');
        self::assertSame('New Leads', $suiteCrm->sql("SELECT name FROM konnek_webhook_subscriptions WHERE id = '$subscriptionId' AND deleted = 0"), 'the subscription is still there');
        self::assertSame('sent', $suiteCrm->awaitDelivery($suiteCrm->createLead('Berg'))['status'], 'the subscription still fires');
        self::assertTrue($suiteCrm->uninstallIsOffered(self::PACKAGE_NAME), 'the Module Loader still offers Uninstall');
    }
}
