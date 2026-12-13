<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Who may see and change subscriptions: an administrator only. A subscription holds the key and the signing secret
 * that let someone send messages to konnek as SuiteCRM, so a user who is no administrator and holds no role must get
 * neither a subscription nor a way to make one, on any path into SuiteCRM.
 */
final class SubscriptionAccessTest extends WebhookTestCase
{
    private const USER = 'mia';
    private const PASSWORD = 'Mia-password-1';
    private const MODULE = 'KonnekWebhookSubscriptions';

    private Session $user;
    private string $subscriptionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subscriptionId = $this->subscribeTo('Leads', ['created']);
        $this->suiteCrm->createUser(self::USER, self::PASSWORD);
        $this->user = $this->suiteCrm->signedInAs(self::USER, self::PASSWORD);
    }

    #[Group('suitecrm-8')]
    public function testAnAdministratorListsSubscriptionsThroughGraphQl(): void
    {
        $list = $this->suiteCrm->administrator()->graphql($this->recordList());

        self::assertStringContainsString('"name":"New Leads"', $list['body']);
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorListsNoSubscriptionThroughGraphQl(): void
    {
        $list = $this->user->graphql($this->recordList());

        // SuiteCRM's own refusal of a list the user's ACL denies: ListViewDataPort throws 'No access to list'.
        self::assertSame(
            '{"errors":[{"message":"Internal server error","locations":[{"line":1,"column":9}],"path":["recordList"]}],"data":{"recordList":null}}',
            $list['body']
        );
    }

    public function testAUserWhoIsNoAdministratorGetsNoSubscriptionFromTheLegacyList(): void
    {
        $page = $this->user->legacyGet('module=' . self::MODULE . '&action=index');

        $this->assertRefused($page['body']);
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorGetsNoSubscriptionFromGraphQlEither(): void
    {
        $record = $this->user->graphql('query { record(module:"' . self::MODULE . '", record:"' . $this->subscriptionId . '") { attributes } }');

        self::assertStringNotContainsString('New Leads', $record['body']);
        self::assertStringNotContainsString('key_value', $record['body']);
    }

    #[DataProvider('screensOfASubscription')]
    public function testAUserWhoIsNoAdministratorOpensNoScreenOfASubscription(string $query): void
    {
        $page = $this->user->legacyGet('module=' . self::MODULE . '&' . sprintf($query, $this->subscriptionId));

        $this->assertRefused($page['body']);
    }

    /** @return array<string, array{string}> */
    public static function screensOfASubscription(): array
    {
        return [
            'the detail view' => ['action=DetailView&record=%s'],
            'the edit form' => ['action=EditView&record=%s'],
            'the form for a new one' => ['action=EditView'],
        ];
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorCreatesNoSubscriptionThroughGraphQl(): void
    {
        $this->user->graphql(
            'mutation { saveRecord(input:{module:"' . self::MODULE . '", attributes:{name:"Mine", module_name:"Tasks",'
            . ' address:"http://konnek.invalid/x"}}) { record { id } } }'
        );

        $this->assertNoSubscriptionWasMadeFor('Tasks');
    }

    public function testAUserWhoIsNoAdministratorCreatesNoSubscriptionThroughTheLegacyForm(): void
    {
        $this->user->legacyPost($this->legacyForm(['name' => 'Mine', 'module_name' => 'Notes']));

        $this->assertNoSubscriptionWasMadeFor('Notes');
    }

    #[Group('suitecrm-8')]
    public function testAUserWhoIsNoAdministratorChangesNoSubscriptionThroughGraphQl(): void
    {
        $this->user->graphql(
            'mutation { saveRecord(input:{module:"' . self::MODULE . '", attributes:{id:"' . $this->subscriptionId
            . '", name:"Renamed"}}) { record { id } } }'
        );

        self::assertSame('New Leads', $this->suiteCrm->sql("SELECT name FROM konnek_webhook_subscriptions WHERE id = '$this->subscriptionId'"));
    }

    public function testAUserWhoIsNoAdministratorDeletesNoSubscriptionThroughTheLegacyScreens(): void
    {
        $this->user->legacyPost(['module' => self::MODULE, 'action' => 'Delete', 'record' => $this->subscriptionId]);

        self::assertSame(1, $this->suiteCrm->subscriptionCount());
    }

    private function recordList(): string
    {
        return 'query { recordList(module:"' . self::MODULE . '", limit: 10) { records } }';
    }

    /** SuiteCRM's refusal in place of the page: no subscription, no key, no signing secret in what came back. */
    private function assertRefused(string $body): void
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~si', '', $body))));
        self::assertStringNotContainsString('New Leads', $text);
        self::assertStringNotContainsString(self::KEY, $body);
        self::assertStringNotContainsString(self::SECRET, $body);
        self::assertStringContainsString('Unauthorized access to administration.', $text);
    }

    private function assertNoSubscriptionWasMadeFor(string $module): void
    {
        self::assertSame(1, $this->suiteCrm->subscriptionCount(), 'only the subscription of setUp exists');
        self::assertFalse($this->suiteCrm->watches($module), "SuiteCRM was told to call the add-on for $module");
    }

    /**
     * What the edit form sends to save a new subscription.
     *
     * @param array<string, string> $changes
     *
     * @return array<string, string|list<string>>
     */
    private function legacyForm(array $changes): array
    {
        return $changes + [
            'module' => self::MODULE,
            'action' => 'Save',
            'name' => 'New',
            'module_name' => 'Leads',
            'events' => ['created'],
            'address' => 'http://konnek.invalid/x',
            'key_value' => 'a-key',
            'signing_secret' => 'a-secret',
            'active' => '1',
        ];
    }
}
