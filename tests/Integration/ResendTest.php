<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

/** What an admin's Send again does with failed deliveries. */
final class ResendTest extends WebhookTestCase
{
    public function testAResentDeliveryIsTheSameMessageSentWithTheCurrentKey(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401, times: 1);
        $this->konnek->answersPostWith(self::PATH, 200);
        $subscriptionId = $this->subscribeTo('Leads', ['created']);
        $leadId = $this->suiteCrm->createLead('Berg');
        self::assertSame('failed', $this->suiteCrm->awaitDelivery($leadId)['status']);
        $this->suiteCrm->updateRecord(
            'KonnekWebhookSubscriptions',
            $subscriptionId,
            ['key_value' => 'renewed-key', 'signing_secret' => 'renewed-secret']
        );

        $this->suiteCrm->resendFailed();

        self::assertSame(
            ['status' => 'sent', 'reason_code' => '', 'http_status' => '200'],
            $this->suiteCrm->awaitDelivery($leadId)
        );
        [$first, $second] = $this->konnek->received(self::PATH);
        self::assertMatchesRegularExpression(self::UUID, $first['headers']['konnek-delivery-id']);
        self::assertSame($first['headers']['konnek-delivery-id'], $second['headers']['konnek-delivery-id']);
        self::assertSame($first['body'], $second['body']);
        self::assertSame('Bearer ' . self::KEY, $first['headers']['authorization']);
        self::assertSame('Bearer renewed-key', $second['headers']['authorization']);
        $this->assertSignedWith($second, 'renewed-secret');
    }

    public function testSendingAllFailedAgainLeavesADeletedSubscriptionsDeliveryFailed(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401, times: 2);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscribeTo('Leads', ['created']);
        $contactsSubscriptionId = $this->subscribeTo('Contacts', ['created']);
        $leadId = $this->suiteCrm->createLead('Berg');
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Kurz']);
        $this->suiteCrm->awaitDelivery($leadId);
        $this->suiteCrm->awaitDelivery($contactId);
        $this->suiteCrm->deleteRecord('KonnekWebhookSubscriptions', $contactsSubscriptionId);

        $this->suiteCrm->resendFailed();

        self::assertSame('sent', $this->suiteCrm->awaitDelivery($leadId)['status']);
        self::assertSame(
            ['status' => 'failed', 'reason_code' => 'refused', 'http_status' => '401'],
            $this->suiteCrm->awaitDelivery($contactId)
        );
        self::assertCount(3, $this->konnek->received(self::PATH));
    }

    public function testSeveralFailedDeliveriesAreSentAgainOldestFirst(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401, times: 3);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscribeTo('Leads', ['created', 'updated']);
        $leadId = $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->awaitDelivery($leadId);
        $this->aSecondPasses();
        $this->suiteCrm->updateRecord('Leads', $leadId, ['phone_work' => '+49 30 1']);
        $this->aSecondPasses();
        $this->suiteCrm->updateRecord('Leads', $leadId, ['phone_work' => '+49 30 2']);
        $this->suiteCrm->awaitNoSendInTheBackground();

        $this->suiteCrm->resendFailed();

        $this->suiteCrm->awaitNoSendInTheBackground();
        $sentAgain = array_slice($this->messagesReceived(), 3);
        self::assertSame(['created', 'updated', 'updated'], array_column($sentAgain, 'event'));
        self::assertSame(
            ['', '+49 30 1', '+49 30 2'],
            array_column(array_column($sentAgain, 'record'), 'phone_work')
        );
        self::assertSame('3', $this->suiteCrm->sql("SELECT COUNT(*) FROM konnek_webhook_deliveries WHERE status = 'sent'"));
    }

    public function testOnlyTheSelectedFailedDeliveriesAreSentAgain(): void
    {
        $this->konnek->answersPostWith(self::PATH, 401, times: 3);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscribeTo('Leads', ['created']);
        $anna = $this->suiteCrm->createLead('Berg');
        $ben = $this->suiteCrm->createLead('Kurz');
        $carl = $this->suiteCrm->createLead('Ott');
        foreach ([$anna, $ben, $carl] as $leadId) {
            $this->suiteCrm->awaitDelivery($leadId);
        }

        $this->suiteCrm->resendFailed([$this->suiteCrm->deliveryIdOf($anna), $this->suiteCrm->deliveryIdOf($ben)]);

        $this->suiteCrm->awaitNoSendInTheBackground();
        self::assertSame(
            ['sent', 'sent', 'failed'],
            array_map(fn(string $leadId): string => $this->suiteCrm->awaitDelivery($leadId)['status'], [$anna, $ben, $carl])
        );
        $requested = array_column($this->messagesReceived(), 'record_id');
        self::assertCount(1, array_keys($requested, $carl, true));
        self::assertCount(5, $requested);
    }

    public function testSendingASelectionAgainChangesOnlyItsFailedRows(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, times: 1);
        $this->konnek->answersPostWith(self::PATH, 401, times: 2);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscribeTo('Leads', ['created']);
        $sentLead = $this->suiteCrm->createLead('Berg');
        self::assertSame('sent', $this->suiteCrm->awaitDelivery($sentLead)['status']);
        $ben = $this->suiteCrm->createLead('Kurz');
        $this->suiteCrm->awaitDelivery($ben);
        $carl = $this->suiteCrm->createLead('Ott');
        $this->suiteCrm->awaitDelivery($carl);

        $this->suiteCrm->resendFailed(array_map([$this->suiteCrm, 'deliveryIdOf'], [$sentLead, $ben, $carl]));

        $this->suiteCrm->awaitNoSendInTheBackground();
        $requested = array_count_values(array_map('strval', array_column($this->messagesReceived(), 'record_id')));
        self::assertSame([$sentLead => 1, $ben => 2, $carl => 2], $requested);
        self::assertSame('0', $this->suiteCrm->sql("SELECT COUNT(*) FROM konnek_webhook_deliveries WHERE status <> 'sent'"));
    }
}
