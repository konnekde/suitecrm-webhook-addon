<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/** What becomes of a delivery, by what konnek answers, and that SuiteCRM goes on with the record whatever konnek does. */
final class DeliveryOutcomeTest extends WebhookTestCase
{
    #[DataProvider('answersOfKonnek')]
    public function testKonnekAnswerSetsTheStatusTheReasonAndTheHttpStatus(
        int $answer,
        int $answersAfterSeconds,
        int $waitsSeconds,
        string $reasonCode,
        string $httpStatus,
    ): void {
        $this->konnek->answersPostWith(self::PATH, $answer, delaySeconds: $answersAfterSeconds);
        $this->suiteCrm->sql("INSERT INTO config (category, name, value) VALUES ('konnek_webhooks', 'timeout_seconds', '$waitsSeconds')");
        $this->subscribeTo('Leads', ['created']);

        $leadId = $this->suiteCrm->createLead('Berg');

        $this->assertSame(
            ['status' => 'failed', 'reason_code' => $reasonCode, 'http_status' => $httpStatus],
            $this->suiteCrm->awaitDelivery($leadId)
        );
    }

    /** @return array<string, array{int, int, int, string, string}> */
    public static function answersOfKonnek(): array
    {
        return [
            'answers 401' => [401, 0, 10, 'refused', '401'],
            'answers 404' => [404, 0, 10, 'unreachable', '404'],
            'answers 413' => [413, 0, 10, 'too_large', '413'],
            'answers 422' => [422, 0, 10, 'unprocessable', '422'],
            'answers 429' => [429, 0, 10, 'too_many', '429'],
            'answers 500' => [500, 0, 10, 'error', '500'],
            'answers after 3 s, wait 1 s' => [200, 3, 1, 'timeout', '0'],
        ];
    }

    #[DataProvider('addressesNobodyAnswers')]
    public function testAnAddressNobodyAnswersIsUnreachable(string $address): void
    {
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created'], $address, self::KEY, self::SECRET);

        $leadId = $this->suiteCrm->createLead('Berg');

        $this->assertSame(
            ['status' => 'failed', 'reason_code' => 'unreachable', 'http_status' => '0'],
            $this->suiteCrm->awaitDelivery($leadId)
        );
    }

    /** @return array<string, array{string}> */
    public static function addressesNobodyAnswers(): array
    {
        return [
            'the connection is refused' => ['http://127.0.0.1:9/nobody'],
            'the host name is unknown' => ['http://konnek.invalid/x'],
        ];
    }

    public function testADeleteGoesThroughWhenKonnekRefusesItsDelivery(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401);
        $this->subscribeTo('Leads', ['deleted']);
        $leadId = $this->suiteCrm->createLead('Berg');

        $this->suiteCrm->deleteRecord('Leads', $leadId);

        $this->assertSame('refused', $this->suiteCrm->awaitDelivery($leadId)['reason_code']);
        $this->assertSame('1', $this->suiteCrm->sql("SELECT deleted FROM leads WHERE id = '$leadId'"));
    }

    public function testALinkIsMadeWhenKonnekRefusesItsDelivery(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401);
        $this->subscribeTo('Contacts', ['linked']);
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Berg']);
        $accountId = $this->suiteCrm->createRecord('Accounts', ['name' => 'Berg Elektro']);

        $this->suiteCrm->link('Contacts', $contactId, 'accounts', $accountId);

        $this->assertSame('refused', $this->suiteCrm->awaitDelivery($contactId)['reason_code']);
        $this->assertSame(
            $accountId,
            $this->suiteCrm->sql("SELECT account_id FROM accounts_contacts WHERE contact_id = '$contactId' AND deleted = 0")
        );
    }

    public function testASaveWithoutExecFailsTheDeliveryAndSendsNothing(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscribeTo('Leads', ['created']);
        $this->suiteCrm->disableExec();
        try {
            $leadId = $this->suiteCrm->createLead('Berg');
        } finally {
            $this->suiteCrm->enableExec();
        }

        $this->assertSame('no_background', $this->suiteCrm->awaitDelivery($leadId)['reason_code']);
        $this->assertSame([], $this->messagesReceived());
    }

    public function testASlowKonnekDoesNotHoldUpTheSave(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, delaySeconds: 30);
        $this->subscribeTo('Leads', ['created']);

        $startedAt = microtime(true);
        $this->suiteCrm->createLead('Berg');
        $tookSeconds = microtime(true) - $startedAt;

        $this->assertLessThan(5, $tookSeconds);
        $this->suiteCrm->stopSendsInTheBackground();
    }
}
