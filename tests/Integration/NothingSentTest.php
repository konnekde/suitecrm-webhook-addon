<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/** What a subscription does not ask for is not sent: konnek receives nothing and no delivery is written. */
final class NothingSentTest extends WebhookTestCase
{
    /**
     * @param list<string> $events
     * @param 'update'|'create'|'create a contact'|'delete'|'link'|'unlink' $change
     */
    #[DataProvider('changesNoActiveSubscriptionAsksFor')]
    public function testAChangeNoActiveSubscriptionAsksForSendsNothing(
        string $module,
        array $events,
        ?string $subscriptionChange,
        string $change,
    ): void {
        $leadId = $this->suiteCrm->createLead('Berg');
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Berg']);
        $accountId = $this->suiteCrm->createRecord('Accounts', ['name' => 'Berg Elektro']);
        if ($change === 'unlink') {
            $this->suiteCrm->link('Contacts', $contactId, 'accounts', $accountId);
        }
        $this->konnek->answersPostWith(self::PATH, 200);
        $subscriptionId = $this->subscribeTo($module, $events, $subscriptionChange !== 'inactive');
        if ($subscriptionChange === 'deleted') {
            $this->suiteCrm->deleteRecord('KonnekWebhookSubscriptions', $subscriptionId);
        }
        $this->aSecondPasses();

        match ($change) {
            'update' => $this->suiteCrm->updateRecord('Leads', $leadId, ['phone_work' => '+49 30 1234']),
            'create' => $this->suiteCrm->createLead('Kurz'),
            'create a contact' => $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Kurz']),
            'delete' => $this->suiteCrm->deleteRecord('Leads', $leadId),
            'link' => $this->suiteCrm->link('Contacts', $contactId, 'accounts', $accountId),
            'unlink' => $this->suiteCrm->unlink('Contacts', $contactId, 'accounts', $accountId),
        };

        self::assertSame([], $this->messagesReceived());
        self::assertSame(0, $this->suiteCrm->deliveryCount());
    }

    /** @return array<string, array{string, list<string>, ?string, string}> */
    public static function changesNoActiveSubscriptionAsksFor(): array
    {
        return [
            'update, subscribed to Created' => ['Leads', ['created'], null, 'update'],
            'delete, subscribed to Created and Updated' => ['Leads', ['created', 'updated'], null, 'delete'],
            'link, subscribed to Created' => ['Contacts', ['created'], null, 'link'],
            'unlink, subscribed to Linked' => ['Contacts', ['linked'], null, 'unlink'],
            'create, subscription inactive' => ['Leads', ['created'], 'inactive', 'create'],
            'create, subscription deleted' => ['Leads', ['created'], 'deleted', 'create'],
            'create in another module' => ['Leads', ['created'], null, 'create a contact'],
        ];
    }

    public function testMovingASubscriptionToAnotherModuleStopsTheOldModulesMessages(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200);
        $subscriptionId = $this->subscribeTo('Leads', ['created']);
        $this->suiteCrm->updateRecord('KonnekWebhookSubscriptions', $subscriptionId, ['module_name' => 'Contacts']);

        $this->suiteCrm->createLead('Berg');
        $contactId = $this->suiteCrm->createRecord('Contacts', ['last_name' => 'Berg']);

        $messages = $this->messagesReceived();
        self::assertSame([$contactId], array_column($messages, 'record_id'));
        self::assertSame(['Contacts'], array_column($messages, 'module'));
    }
}
