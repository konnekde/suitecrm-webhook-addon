<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Who may see and change deliveries: an administrator only. A delivery names its subscription and the record it
 * carried, with the message body and the reason it failed, so a user who is no administrator and holds no role must
 * get none of it, on any path into SuiteCRM.
 */
final class DeliveryAccessTest extends WebhookTestCase
{
    private const USER = 'mia';
    private const PASSWORD = 'Mia-password-1';
    private const MODULE = 'KonnekWebhookDeliveries';
    /** What a delivery of the lead holds: its subscription's name, the record's name, a field of the body, the reason. */
    private const DELIVERY_DATA = ['New Leads', 'Secretlead', 'private note', 'konnek did not accept the key'];

    private Session $user;
    private string $deliveryId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->konnek->answersPostWith(self::PATH, 401);
        $this->subscribeTo('Leads', ['created']);
        $leadId = $this->suiteCrm->createLead('Secretlead', 'private note');
        $this->suiteCrm->awaitDelivery($leadId);
        $this->deliveryId = $this->suiteCrm->deliveryIdOf($leadId);
        $this->suiteCrm->createUser(self::USER, self::PASSWORD);
        $this->user = $this->suiteCrm->signedInAs(self::USER, self::PASSWORD);
    }

    public function testAnAdministratorReadsTheDeliveriesInTheLegacyList(): void
    {
        $page = $this->suiteCrm->administrator()->legacyGet('module=' . self::MODULE . '&action=index');

        self::assertStringContainsString('Secretlead', $page['body']);
    }

    #[DataProvider('screensAndActions')]
    public function testAUserWhoIsNoAdministratorGetsNoDeliveryFromTheLegacyScreens(string $query): void
    {
        $page = $this->user->legacyGet('module=' . self::MODULE . '&' . sprintf($query, $this->deliveryId));

        $this->assertRefused($page['body']);
    }

    /** @return array<string, array{string}> */
    public static function screensAndActions(): array
    {
        return [
            'the list' => ['action=index'],
            'the list view' => ['action=ListView'],
            'the detail view' => ['action=DetailView&record=%s'],
            'the edit form' => ['action=EditView&record=%s'],
            'the popup' => ['action=Popup'],
            'the export' => ['action=Export'],
            'send again' => ['action=resend&record=%s'],
        ];
    }

    public function testAUserWhoIsNoAdministratorChangesNoDeliveryThroughTheLegacyScreens(): void
    {
        $this->user->legacyPost(['module' => self::MODULE, 'action' => 'Save', 'record' => $this->deliveryId, 'status' => 'sent']);
        $this->user->legacyPost(['module' => self::MODULE, 'action' => 'Delete', 'record' => $this->deliveryId]);

        self::assertSame(
            "failed\t0",
            $this->suiteCrm->sql("SELECT status, deleted FROM konnek_webhook_deliveries WHERE id = '$this->deliveryId'")
        );
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorListsNoDeliveryThroughGraphQl(): void
    {
        $list = $this->user->graphql('query { recordList(module:"' . self::MODULE . '", limit: 10) { records } }');

        $this->assertNoDeliveryData($list['body']);
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorGetsNoDeliveryFromGraphQlEither(): void
    {
        $record = $this->user->graphql('query { record(module:"' . self::MODULE . '", record:"' . $this->deliveryId . '") { attributes } }');

        $this->assertNoDeliveryData($record['body']);
        self::assertStringContainsString('"errors"', $record['body']);
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorChangesNoDeliveryThroughGraphQl(): void
    {
        $this->user->graphql(
            'mutation { saveRecord(input:{module:"' . self::MODULE . '", attributes:{id:"' . $this->deliveryId
            . '", status:"sent"}}) { record { id } } }'
        );

        self::assertSame('failed', $this->suiteCrm->sql("SELECT status FROM konnek_webhook_deliveries WHERE id = '$this->deliveryId'"));
    }

    /** SuiteCRM's refusal in place of the page: no delivery data in what came back. */
    private function assertRefused(string $body): void
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~si', '', $body))));
        $this->assertNoDeliveryData($body);
        self::assertStringContainsString('Unauthorized access to administration.', $text);
    }

    private function assertNoDeliveryData(string $body): void
    {
        $found = array_values(array_filter(self::DELIVERY_DATA, static fn(string $data): bool => str_contains($body, $data)));
        self::assertSame([], $found, 'delivery data in the response');
    }
}
