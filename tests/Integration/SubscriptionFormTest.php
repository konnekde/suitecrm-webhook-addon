<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * What an administrator's saves do, on the edit form and over GraphQL: the form never gives back the stored key and
 * signing secret, an empty field keeps the stored value, and every save is checked by the same rules.
 */
final class SubscriptionFormTest extends WebhookTestCase
{
    private const MODULE = 'KonnekWebhookSubscriptions';

    private Session $admin;
    private string $subscriptionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscriptionId = $this->subscribeTo('Leads', ['created']);
        $this->admin = $this->suiteCrm->administrator();
    }

    public function testTheEditFormOfAnAdministratorHoldsNeitherTheKeyNorTheSigningSecret(): void
    {
        $page = $this->admin->legacyGet('module=' . self::MODULE . '&action=EditView&record=' . $this->subscriptionId);

        self::assertStringNotContainsString(self::KEY, $page['body']);
        self::assertStringNotContainsString(self::SECRET, $page['body']);
        self::assertStringContainsString('Leave empty to keep the stored value.', $page['body']);
    }

    public function testTheFormForANewSubscriptionHasNoHintAboutAStoredValue(): void
    {
        $page = $this->admin->legacyGet('module=' . self::MODULE . '&action=EditView');

        self::assertStringNotContainsString('Leave empty to keep the stored value.', $page['body']);
    }

    #[DataProvider('entriesInTheEditForm')]
    public function testAnEmptyKeyOrSigningSecretInTheEditFormKeepsTheStoredOne(
        string $enteredKey,
        string $enteredSecret,
        string $keySentWith,
        string $secretSentWith,
    ): void {
        $page = $this->admin->legacyPost($this->form([
            'record' => $this->subscriptionId,
            'name' => 'Renamed leads',
            'key_value' => $enteredKey,
            'signing_secret' => $enteredSecret,
        ]));

        self::assertSame(
            'Renamed leads',
            $this->suiteCrm->sql("SELECT name FROM konnek_webhook_subscriptions WHERE id = '$this->subscriptionId'"),
            'the save went through: ' . strip_tags($page['body'])
        );
        $this->suiteCrm->createLead('Berg');
        self::assertCount(1, $this->messagesReceived());
        $requests = $this->konnek->received(self::PATH);
        self::assertSame('Bearer ' . $keySentWith, $requests[0]['headers']['authorization']);
        $this->assertSignedWith($requests[0], $secretSentWith);
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function entriesInTheEditForm(): array
    {
        return [
            'both are empty' => ['', '', self::KEY, self::SECRET],
            'only the key is entered' => ['new-key', '', 'new-key', self::SECRET],
            'only the signing secret is entered' => ['', 'new-secret', self::KEY, 'new-secret'],
        ];
    }

    #[DataProvider('formsToRefuse')]
    public function testTheFormRefusesANewSubscriptionWithoutAKeyOrASigningSecret(string $field): void
    {
        $page = $this->admin->legacyPost($this->form([$field => '']));

        self::assertSame(1, $this->suiteCrm->subscriptionCount());
        self::assertStringContainsString('"' . $field . '":"Required."', $page['body']);
    }

    /** @return array<string, array{string}> */
    public static function formsToRefuse(): array
    {
        return ['no key' => ['key_value'], 'no signing secret' => ['signing_secret']];
    }

    public function testAnAdministratorCreatesASubscriptionThroughTheForm(): void
    {
        $this->admin->legacyPost($this->form(['module_name' => 'Calls']));

        self::assertSame(2, $this->suiteCrm->subscriptionCount());
        self::assertTrue($this->suiteCrm->watches('Calls'));
    }

    #[DataProvider('savesToRefuse')]
    public function testAnAdministratorsInvalidSaveThroughTheFormIsRefused(string $address, string $events): void
    {
        $this->admin->legacyPost($this->form(['module_name' => 'Meetings', 'address' => $address, 'events' => $events === '[]' ? '' : ['created']]));

        self::assertSame(1, $this->suiteCrm->subscriptionCount());
        self::assertFalse($this->suiteCrm->watches('Meetings'));
    }

    #[Group('suitecrm-8')]
    public function testAnAdministratorCreatesASubscriptionThroughGraphQl(): void
    {
        $saved = $this->admin->graphql($this->save('Calls', 'http://konnek.invalid/x', '["created"]'));

        self::assertStringNotContainsString('"errors"', $saved['body']);
        self::assertSame(2, $this->suiteCrm->subscriptionCount());
        self::assertTrue($this->suiteCrm->watches('Calls'));
    }

    #[Group('suitecrm-8')]
    #[DataProvider('savesToRefuse')]
    public function testAnAdministratorsInvalidSaveThroughGraphQlIsRefused(string $address, string $events): void
    {
        $saved = $this->admin->graphql($this->save('Meetings', $address, $events));

        self::assertStringContainsString('"errors"', $saved['body']);
        self::assertSame(1, $this->suiteCrm->subscriptionCount());
        self::assertFalse($this->suiteCrm->watches('Meetings'));
    }

    /** @return array<string, array{string, string}> */
    public static function savesToRefuse(): array
    {
        return [
            'the address is no http address' => ['ftp://konnek.invalid/x', '["created"]'],
            'no event is ticked' => ['http://konnek.invalid/x', '[]'],
        ];
    }

    private function save(string $module, string $address, string $events): string
    {
        return 'mutation { saveRecord(input:{module:"' . self::MODULE . '", attributes:{name:"Mine", module_name:"' . $module
            . '", events:' . $events . ', address:"' . $address . '", key_value:"a-key", signing_secret:"a-secret"}}) { record { id } } }';
    }

    /**
     * What the edit form sends.
     *
     * @param array<string, string|list<string>> $changes
     *
     * @return array<string, string|list<string>>
     */
    private function form(array $changes): array
    {
        return $changes + [
            'module' => self::MODULE,
            'action' => 'Save',
            'name' => 'New',
            'module_name' => 'Leads',
            'events' => ['created'],
            'address' => $this->konnek->url(self::PATH),
            'key_value' => 'a-key',
            'signing_secret' => 'a-secret',
            'active' => '1',
        ];
    }
}
