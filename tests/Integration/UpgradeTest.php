<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\AddOnZip;
use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Scenario: an administrator installs a newer zip over the installed one, without uninstalling first. It runs on a
 * stack of its own, because it changes which version is installed.
 */
final class UpgradeTest extends TestCase
{
    private const PACKAGE_NAME = 'konnek webhooks';
    private const PATH = '/hooks/konnek';

    public function testInstallingANewerZipKeepsTheSubscriptionsAndTheAddOnUninstallable(): void
    {
        $stack = Stack::ownWithoutAddOn();
        $suiteCrm = $stack->suiteCrm;
        $stack->konnek->answersPostWith(self::PATH, 200);
        $suiteCrm->installAddOn(AddOnZip::builtAs('1.0.0'));
        $subscriptionId = $suiteCrm->createSubscription(
            'New Leads',
            'Leads',
            ['created'],
            $stack->konnek->url(self::PATH),
            'test-key',
            'test-signing-secret'
        );

        $suiteCrm->installAddOn(AddOnZip::builtAs('1.0.1'));

        self::assertSame('1.0.1', $suiteCrm->sql("SELECT GROUP_CONCAT(version) FROM upgrade_history WHERE id_name = 'konnek_webhooks' AND status = 'installed'"), 'the newer version took the older one\'s place');
        self::assertSame('New Leads', $suiteCrm->sql("SELECT name FROM konnek_webhook_subscriptions WHERE id = '$subscriptionId' AND deleted = 0"), 'the subscription is still there');
        self::assertSame('sent', $suiteCrm->awaitDelivery($suiteCrm->createLead('Berg'))['status'], 'the subscription still fires');
        self::assertTrue($suiteCrm->uninstallIsOffered(self::PACKAGE_NAME), 'the Module Loader still offers Uninstall');
    }
}
