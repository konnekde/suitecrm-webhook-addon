<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use PHPUnit\Framework\Attributes\DataProvider;

/** Scenario: an administrator copies the subscriptions out of SuiteCRM with the export script and back with import. */
final class SubscriptionBackupTest extends WebhookTestCase
{
    private const EXPORT = 'export_subscriptions.php';
    private const IMPORT = 'import_subscriptions.php';

    public function testExportPrintsEverySubscriptionWithItsKeyAndSigningSecretAsPlainText(): void
    {
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created', 'updated'], 'https://konnek.example/hooks/leads', 'fake-key-leads', 'fake-secret-leads');
        $this->suiteCrm->createSubscription('Old Contacts', 'Contacts', ['deleted'], 'https://konnek.example/hooks/contacts', 'fake-key-contacts', 'fake-secret-contacts', false);

        $run = $this->suiteCrm->runAddOnScript(self::EXPORT);

        self::assertSame(0, $run['code'], $run['error']);
        self::assertSame("The output holds live keys and signing secrets: keep it like a password.\n", $run['error']);
        self::assertSame(
            [
                'format_version' => 1,
                'subscriptions' => [
                    [
                        'name' => 'New Leads',
                        'module_name' => 'Leads',
                        'events' => ['created', 'updated'],
                        'address' => 'https://konnek.example/hooks/leads',
                        'key' => 'fake-key-leads',
                        'signing_secret' => 'fake-secret-leads',
                        'active' => true,
                    ],
                    [
                        'name' => 'Old Contacts',
                        'module_name' => 'Contacts',
                        'events' => ['deleted'],
                        'address' => 'https://konnek.example/hooks/contacts',
                        'key' => 'fake-key-contacts',
                        'signing_secret' => 'fake-secret-contacts',
                        'active' => false,
                    ],
                ],
            ],
            json_decode($run['output'], true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testExportToAFileMakesItReadableByItsOwnerOnlyAndWarnsThatItHoldsSecrets(): void
    {
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created'], 'https://konnek.example/hooks/leads', 'fake-key-leads', 'fake-secret-leads');
        $file = '/tmp/' . bin2hex(random_bytes(4)) . '.json';
        $this->suiteCrm->putFile($file, 'left over, readable by everyone');

        $run = $this->suiteCrm->runAddOnScript(self::EXPORT, [$file]);

        self::assertSame(0, $run['code'], $run['error']);
        self::assertSame('600', $this->suiteCrm->fileMode($file));
        self::assertStringContainsString('fake-key-leads', $this->suiteCrm->fileContents($file));
        self::assertSame("Exported 1 subscription(s) to $file\n", $run['output']);
        self::assertSame("$file holds live keys and signing secrets: keep it like a password and delete it after use.\n", $run['error']);
    }

    public function testImportCreatesTheSubscriptionsOfAFileWithTheirKeysAndSigningSecrets(): void
    {
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created', 'updated'], 'https://konnek.example/hooks/leads', 'fake-key-leads', 'fake-secret-leads');
        $this->suiteCrm->createSubscription('Old Contacts', 'Contacts', ['deleted'], 'https://konnek.example/hooks/contacts', 'fake-key-contacts', 'fake-secret-contacts', false);
        $file = $this->exportedFile();
        $exported = $this->suiteCrm->fileContents($file);
        $this->suiteCrm->sql('DELETE FROM konnek_webhook_subscriptions');

        $run = $this->suiteCrm->runAddOnScript(self::IMPORT, [$file]);

        self::assertSame(0, $run['code'], $run['error']);
        self::assertSame("created 2, skipped 0\n", $run['output']);
        self::assertSame($exported, $this->suiteCrm->runAddOnScript(self::EXPORT)['output']);
    }

    /** The other SuiteCRM is a stack of its own, a fresh install with a key of its own for the secrets it stores. */
    public function testASubscriptionMovedToANewSuiteCrmSendsWithTheSameKeyAndSigningSecret(): void
    {
        $newStack = Stack::ownWithoutAddOn();
        $newStack->suiteCrm->installAddOn(Stack::builtZip());
        $newStack->konnek->answersPostWith(self::PATH, 200);
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created'], $newStack->konnek->url(self::PATH), self::KEY, self::SECRET);
        $file = $this->exportedFile();
        $newStack->suiteCrm->putFile($file, $this->suiteCrm->fileContents($file));

        $imported = $newStack->suiteCrm->runAddOnScript(self::IMPORT, [$file]);

        self::assertSame("created 1, skipped 0\n", $imported['output'], $imported['error']);
        $leadId = $newStack->suiteCrm->createLead('Berg');
        self::assertSame('sent', $newStack->suiteCrm->awaitDelivery($leadId)['status']);
        [$request] = $newStack->konnek->received(self::PATH);
        self::assertSame('Bearer ' . self::KEY, $request['headers']['authorization']);
        $this->assertSignedWith($request, self::SECRET);
        self::assertSame($leadId, $this->messageIn($request)['record_id']);
    }

    public function testImportingTheSameFileTwiceCreatesNoDuplicates(): void
    {
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created'], 'https://konnek.example/hooks/leads', 'fake-key-leads', 'fake-secret-leads');
        $file = $this->exportedFile();
        $this->suiteCrm->sql('DELETE FROM konnek_webhook_subscriptions');
        $this->suiteCrm->runAddOnScript(self::IMPORT, [$file]);

        $second = $this->suiteCrm->runAddOnScript(self::IMPORT, [$file]);

        self::assertSame("created 0, skipped 1\n", $second['output']);
        self::assertSame('1', $this->suiteCrm->sql('SELECT COUNT(*) FROM konnek_webhook_subscriptions WHERE deleted = 0'));
    }

    /** @return array<string, array{string, string}> */
    public static function filesImportRefuses(): array
    {
        $entry = '{"name":"New Leads","module_name":"Leads","events":["created"],"address":"https://konnek.example/hooks/leads","key":"fake-key-leads","signing_secret":"fake-secret-leads","active":true}';

        return [
            'a newer format version' => ['{"format_version":2,"subscriptions":[' . $entry . ']}', "unknown format_version (2): this add-on reads format_version 1\n"],
            'no format version' => ['{"subscriptions":[' . $entry . ']}', "unknown format_version (none): this add-on reads format_version 1\n"],
            'text that is not JSON' => ['{"format_version":', "the file is not JSON: Syntax error\n"],
            'a subscription without a key' => [
                '{"format_version":1,"subscriptions":[' . $entry . ',' . str_replace('"key":"fake-key-leads",', '', $entry) . ']}',
                "subscription 2: key: Required.\n",
            ],
        ];
    }

    #[DataProvider('filesImportRefuses')]
    public function testImportRefusesAFileItDoesNotUnderstandAndCreatesNothing(string $contents, string $message): void
    {
        $file = '/tmp/' . bin2hex(random_bytes(4)) . '.json';
        $this->suiteCrm->putFile($file, $contents);

        $run = $this->suiteCrm->runAddOnScript(self::IMPORT, [$file]);

        self::assertSame(['code' => 1, 'output' => '', 'error' => $message], $run);
        self::assertSame('0', $this->suiteCrm->sql('SELECT COUNT(*) FROM konnek_webhook_subscriptions'));
    }

    /** @return array<string, array{list<string>}> */
    public static function missingFileArguments(): array
    {
        return ['no argument' => [[]], 'an empty argument' => [['']]];
    }

    /** @param list<string> $arguments */
    #[DataProvider('missingFileArguments')]
    public function testImportWithoutAFileNameSaysHowToUseIt(array $arguments): void
    {
        $run = $this->suiteCrm->runAddOnScript(self::IMPORT, $arguments);

        self::assertSame(
            ['code' => 1, 'output' => '', 'error' => "Usage: php import_subscriptions.php <file>|-  (- reads the standard input)\n"],
            $run
        );
    }

    public function testImportReadsTheDocumentFromTheStandardInputWhenTheFileNameIsADash(): void
    {
        $this->suiteCrm->createSubscription('New Leads', 'Leads', ['created'], 'https://konnek.example/hooks/leads', 'fake-key-leads', 'fake-secret-leads');
        $document = $this->suiteCrm->runAddOnScript(self::EXPORT)['output'];
        $this->suiteCrm->sql('DELETE FROM konnek_webhook_subscriptions');

        $run = $this->suiteCrm->runAddOnScript(self::IMPORT, ['-'], $document);

        self::assertSame("created 1, skipped 0\n", $run['output'], $run['error']);
    }

    /** @return array<string, array{string}> */
    public static function scripts(): array
    {
        return ['export' => [self::EXPORT], 'import' => [self::IMPORT]];
    }

    #[DataProvider('scripts')]
    public function testSuiteCrmsWebServerRefusesABrowserRequestForAScript(string $script): void
    {
        $this->subscribeTo('Leads', ['created']);

        $response = $this->suiteCrm->webGet('/legacy/custom/include/konnek_webhooks/' . $script);

        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString(self::KEY, $response['body']);
    }

    /** A web server that does not read SuiteCRM's .htaccess (nginx, say) hands the request to the script itself. */
    #[DataProvider('scripts')]
    public function testAScriptThatAWebServerHandsARequestAnswersNothingButNotFound(string $script): void
    {
        $this->subscribeTo('Leads', ['created']);

        $response = $this->suiteCrm->getFromPhpWebServer('/custom/include/konnek_webhooks/' . $script);

        self::assertSame(['status' => 404, 'body' => ''], $response);
    }

    /** The path of a file the export script wrote in the container. */
    private function exportedFile(): string
    {
        $file = '/tmp/' . bin2hex(random_bytes(4)) . '.json';
        $this->suiteCrm->runAddOnScript(self::EXPORT, [$file]);

        return $file;
    }
}
