<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

/** konnek asks for new keys with a header on an accepted delivery; the add-on fetches them and goes on with them. */
final class KeyRenewalTest extends WebhookTestCase
{
    private const RENEW_DUE = ['Konnek-Key-Renew' => 'due'];
    private const RENEWED_KEYS = '{"key":"renewed-key","signing_secret":"renewed-secret"}';
    private const KEYS_PATH = self::PATH . '/keys';

    public function testTheAddOnFetchesNewKeysWhenKonnekSaysSoAndSendsTheNextMessageWithThem(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, self::RENEW_DUE, times: 1);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->konnek->answersPostWith(self::KEYS_PATH, 200, body: self::RENEWED_KEYS);
        $this->subscribeTo('Leads', ['created']);

        $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->awaitNoSendInTheBackground();
        $this->suiteCrm->createLead('Kurz');
        $this->suiteCrm->awaitNoSendInTheBackground();

        [$renewal] = $this->konnek->received(self::KEYS_PATH);
        self::assertSame('POST', $renewal['method']);
        self::assertSame('Bearer ' . self::KEY, $renewal['headers']['authorization']);
        $this->assertSignedWith($renewal, self::SECRET);
        [$before, $after] = $this->konnek->received(self::PATH);
        self::assertSame('Bearer ' . self::KEY, $before['headers']['authorization']);
        self::assertSame('Bearer renewed-key', $after['headers']['authorization']);
        $this->assertSignedWith($after, 'renewed-secret');
    }

    public function testARenewalKonnekRefusesKeepsTheOldKeyAndTheNextDueDeliveryTriesAgain(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, self::RENEW_DUE);
        $this->konnek->answersPostWith(self::KEYS_PATH, 429, body: self::RENEWED_KEYS, times: 1);
        $this->konnek->answersPostWith(self::KEYS_PATH, 200, body: self::RENEWED_KEYS);
        $this->subscribeTo('Leads', ['created']);

        foreach (['Berg', 'Kurz', 'Ott'] as $lastName) {
            $this->suiteCrm->createLead($lastName);
            $this->suiteCrm->awaitNoSendInTheBackground();
        }

        self::assertSame(
            ['Bearer ' . self::KEY, 'Bearer ' . self::KEY, 'Bearer renewed-key'],
            array_column(array_column($this->konnek->received(self::PATH), 'headers'), 'authorization')
        );
        self::assertSame(
            ['Bearer ' . self::KEY, 'Bearer ' . self::KEY, 'Bearer renewed-key'],
            array_column(array_column($this->konnek->received(self::KEYS_PATH), 'headers'), 'authorization')
        );
    }

    public function testTwoDeliveriesToldToRenewAtTheSameTimeRenewTheKeysOnlyOnce(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, self::RENEW_DUE, times: 2);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->konnek->answersPostWith(self::KEYS_PATH, 200, body: self::RENEWED_KEYS, delaySeconds: 3);
        $this->subscribeTo('Leads', ['created']);

        $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->createLead('Kurz');
        $this->suiteCrm->awaitNoSendInTheBackground();
        $this->suiteCrm->createLead('Ott');
        $this->suiteCrm->awaitNoSendInTheBackground();

        self::assertCount(1, $this->konnek->received(self::KEYS_PATH));
        self::assertSame(
            'Bearer renewed-key',
            array_column(array_column($this->konnek->received(self::PATH), 'headers'), 'authorization')[2]
        );
    }

    public function testTwoSubscriptionsHoldingTheSameKeysBothGetTheNewKey(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, self::RENEW_DUE, times: 1);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->konnek->answersPostWith(self::KEYS_PATH, 200, body: self::RENEWED_KEYS);
        $this->subscribeTo('Leads', ['created']);
        $this->subscribeTo('Contacts', ['created']);

        $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->awaitNoSendInTheBackground();
        $this->suiteCrm->createLead('Kurz');
        $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Ott']);
        $this->suiteCrm->awaitNoSendInTheBackground();

        self::assertSame(
            ['Bearer ' . self::KEY, 'Bearer renewed-key', 'Bearer renewed-key'],
            array_column(array_column($this->konnek->received(self::PATH), 'headers'), 'authorization')
        );
        self::assertCount(1, $this->konnek->received(self::KEYS_PATH));
    }

    public function testAKeyRenewalIsStoredInASubscriptionThatNoLongerPassesTheFormRules(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200, self::RENEW_DUE, times: 1);
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->konnek->answersPostWith(self::KEYS_PATH, 200, body: self::RENEWED_KEYS);
        $subscriptionId = $this->subscribeTo('Leads', ['created']);
        $this->suiteCrm->sql("UPDATE konnek_webhook_subscriptions SET name = '' WHERE id = '$subscriptionId'");

        $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->awaitNoSendInTheBackground();
        $this->suiteCrm->createLead('Kurz');
        $this->suiteCrm->awaitNoSendInTheBackground();

        [$before, $after] = $this->konnek->received(self::PATH);
        self::assertSame('Bearer ' . self::KEY, $before['headers']['authorization']);
        self::assertSame('Bearer renewed-key', $after['headers']['authorization']);
        $this->assertSignedWith($after, 'renewed-secret');
        self::assertSame('', $this->suiteCrm->sql("SELECT name FROM konnek_webhook_subscriptions WHERE id = '$subscriptionId'"), 'nothing else was changed');
    }
}
