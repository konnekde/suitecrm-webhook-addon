<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

/** Scenario: konnek refuses a message, and the administrator sees on the Admin page that one failed. */
final class FailedCountTest extends WebhookTestCase
{
    public function testTheAdminPageCountsTheFailedDeliveriesInTheTitleOfTheirLink(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401);
        $this->subscribeTo('Leads', ['created']);
        $this->suiteCrm->awaitDelivery($this->suiteCrm->createLead('Berg'));

        self::assertSame('Webhook deliveries (1 failed)', $this->titleOfTheDeliveriesLink());

        $this->suiteCrm->sql('DELETE FROM konnek_webhook_deliveries');

        self::assertSame('Webhook deliveries', $this->titleOfTheDeliveriesLink());
    }

    private function titleOfTheDeliveriesLink(): string
    {
        $page = $this->suiteCrm->administrator()->legacyGet('module=Administration&action=index')['body'];
        preg_match('~<a id=[\'"]konnek_webhook_deliveries[\'"][^>]*>(.*?)</a>~s', $page, $link) === 1
            || self::fail('the Admin page has no link to the deliveries');

        return trim(html_entity_decode(strip_tags($link[1])));
    }
}
