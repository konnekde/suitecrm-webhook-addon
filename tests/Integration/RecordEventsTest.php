<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/** What konnek is told about each kind of change to a record: the event, the record as it was, and the link. */
final class RecordEventsTest extends WebhookTestCase
{
    private const RELATED_KEYS = ['related_module', 'related_id', 'relationship'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->konnek->answersPostWith(self::PATH, 200);
    }

    public function testChangingALeadSendsUpdatedWithTheNewValue(): void
    {
        $this->subscribeTo('Leads', ['created', 'updated']);
        $leadId = $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->awaitDelivery($leadId);
        $this->aSecondPasses();

        $this->suiteCrm->updateRecord('Leads', $leadId, ['phone_work' => '+49 30 1234']);

        $messages = $this->messagesReceived();
        self::assertSame(['created', 'updated'], array_column($messages, 'event'));
        self::assertSame([$leadId, $leadId], array_column($messages, 'record_id'));
        self::assertSame('', $messages[0]['record']['phone_work']);
        self::assertSame('+49 30 1234', $messages[1]['record']['phone_work']);
        foreach (self::RELATED_KEYS as $key) {
            self::assertArrayNotHasKey($key, $messages[1]);
        }
    }

    #[DataProvider('savesOfAnExistingLead')]
    public function testSavingALeadAgainSendsUpdated(bool $loadedFirst): void
    {
        $this->subscribeTo('Leads', ['created', 'updated']);
        $leadId = $this->suiteCrm->createLead('Berg');
        $this->suiteCrm->awaitDelivery($leadId);
        $this->aSecondPasses();

        $loadedFirst
            ? $this->suiteCrm->updateRecord('Leads', $leadId, ['last_name' => 'Berg'])
            : $this->suiteCrm->saveRecordWithoutLoading('Leads', $leadId, ['last_name' => 'Berg-Meier']);

        self::assertSame(['created', 'updated'], array_column($this->messagesReceived(), 'event'));
    }

    /** @return array<string, array{bool}> */
    public static function savesOfAnExistingLead(): array
    {
        return [
            'without a change' => [true],
            'without loading it first' => [false],
        ];
    }

    public function testDeletingALeadSendsItsFieldsAsTheyWereBeforeTheDelete(): void
    {
        $this->subscribeTo('Leads', ['deleted']);
        $leadId = $this->suiteCrm->createLead('Berg', 'wants a call');

        $this->suiteCrm->deleteRecord('Leads', $leadId);

        $messages = $this->messagesReceived();
        self::assertCount(1, $messages);
        self::assertSame('deleted', $messages[0]['event']);
        self::assertSame('Leads', $messages[0]['module']);
        self::assertSame($leadId, $messages[0]['record_id']);
        self::assertSame('Berg', $messages[0]['record']['last_name']);
        self::assertSame('wants a call', $messages[0]['record']['description']);
    }

    #[DataProvider('linkChanges')]
    public function testALinkChangeSendsTheEventWithTheRelatedRecord(string $event, bool $linkedBefore): void
    {
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Berg']);
        $accountId = $this->suiteCrm->createRecord('Accounts', ['name' => 'Berg Elektro']);
        if ($linkedBefore) {
            $this->suiteCrm->link('Contacts', $contactId, 'accounts', $accountId);
        }
        $this->subscribeTo('Contacts', [$event]);

        $linkedBefore
            ? $this->suiteCrm->unlink('Contacts', $contactId, 'accounts', $accountId)
            : $this->suiteCrm->link('Contacts', $contactId, 'accounts', $accountId);

        $messages = $this->messagesReceived();
        self::assertCount(1, $messages);
        self::assertSame($event, $messages[0]['event']);
        self::assertSame('Contacts', $messages[0]['module']);
        self::assertSame($contactId, $messages[0]['record_id']);
        self::assertSame('Accounts', $messages[0]['related_module'] ?? null);
        self::assertSame($accountId, $messages[0]['related_id'] ?? null);
        self::assertSame('accounts_contacts', $messages[0]['relationship'] ?? null);
    }

    /** @return array<string, array{string, bool}> */
    public static function linkChanges(): array
    {
        return [
            'a contact added to a company' => ['linked', false],
            'a contact removed from a company' => ['unlinked', true],
        ];
    }

    public function testSubscribingBothLinkedModulesSendsOneMessagePerSideOfTheLink(): void
    {
        $this->subscribeTo('Contacts', ['linked']);
        $this->subscribeTo('Accounts', ['linked']);
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Berg']);
        $accountId = $this->suiteCrm->createRecord('Accounts', ['name' => 'Berg Elektro']);

        $this->suiteCrm->link('Contacts', $contactId, 'accounts', $accountId);

        $messages = $this->messagesReceived();
        self::assertEqualsCanonicalizing(['Contacts', 'Accounts'], array_column($messages, 'module'));
        self::assertSame(['linked', 'linked'], array_column($messages, 'event'));
    }

    public function testChoosingTheCompanyInAContactsRelateFieldSendsLinked(): void
    {
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Berg']);
        $accountId = $this->suiteCrm->createRecord('Accounts', ['name' => 'Berg Elektro']);
        $this->subscribeTo('Contacts', ['linked']);

        $this->suiteCrm->updateRecord('Contacts', $contactId, ['account_id' => $accountId]);

        $messages = $this->messagesReceived();
        self::assertCount(1, $messages);
        self::assertSame('linked', $messages[0]['event']);
        self::assertSame('Contacts', $messages[0]['module']);
        self::assertSame('Accounts', $messages[0]['related_module'] ?? null);
        self::assertSame($accountId, $messages[0]['related_id'] ?? null);
    }

    #[DataProvider('namesSuiteCrmEncodes')]
    public function testANameWithCharactersSuiteCrmEncodesArrivesAsTyped(string $name): void
    {
        $this->subscribeTo('Accounts', ['created']);

        $accountId = $this->suiteCrm->createRecord('Accounts', ['name' => $name]);

        self::assertSame('sent', $this->suiteCrm->awaitDelivery($accountId)['status']);
        $messages = $this->messagesReceived();
        self::assertCount(1, $messages);
        self::assertSame($name, $messages[0]['record']['name']);
    }

    /** @return array<string, array{string}> */
    public static function namesSuiteCrmEncodes(): array
    {
        return [
            'quotes, an ampersand and an apostrophe' => ['Acme "Elektro" & O\'Neil GmbH'],
            'umlauts' => ['Müller Bäckerei Größe GmbH'],
        ];
    }
}
