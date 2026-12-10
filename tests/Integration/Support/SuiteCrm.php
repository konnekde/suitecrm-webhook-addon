<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use GuzzleHttp\Client;

/** The SuiteCRM container as the tests use it: installed, administered over HTTP, driven by PHP run inside it. */
final class SuiteCrm
{
    private const ADMIN_USER = 'admin';
    private const ADMIN_PASSWORD = 'Admin-password-1';
    private const WEBROOT = '/var/www/html';
    private const WITHOUT_EXEC_INI = '/usr/local/etc/php/conf.d/zz-konnek-without-exec.ini';
    private const ADD_ON_FILE = self::WEBROOT . '/public/legacy/custom/Extension/modules/Administration/Ext/Administration/konnek_webhooks.php';

    public function __construct(
        private string $containerId,
        private string $dbContainerId,
        private string $url,
        private string $dbPassword,
        private string $dbName,
    ) {}

    /** Where this host reaches SuiteCRM, and where SuiteCRM says it is. */
    public function url(): string
    {
        return $this->url;
    }

    /** Lets SuiteCRM's PHP reach this address by a name, as its /etc/hosts says. */
    public function knowHostAs(string $name, string $address): void
    {
        Docker::exec($this->containerId, ['sh', '-c', "echo '$address $name' >> /etc/hosts"]);
    }

    /** SuiteCRM's console installer, which writes the database schema and public/legacy/config.php. */
    public function install(string $dbHost): void
    {
        Docker::exec($this->containerId, [
            'runuser', '-u', 'www-data', '--', 'php', self::WEBROOT . '/bin/console', 'suitecrm:app:install',
            '--no-interaction',
            '--site_username=' . self::ADMIN_USER,
            '--site_password=' . self::ADMIN_PASSWORD,
            '--db_username=root',
            '--db_password=' . $this->dbPassword,
            '--db_host=' . $dbHost,
            '--db_name=' . $this->dbName,
            '--site_host=' . $this->url,
            '--demoData=no',
            '--sys_check_option=true',
        ], 600);
        Docker::exec($this->containerId, ['test', '-f', self::WEBROOT . '/public/legacy/config.php']);
    }

    /**
     * Installs an add-on zip the way an administrator does, in Admin -> Module Loader: signs in on the legacy login
     * form, uploads the zip, presses Install and then Commit. SuiteCRM refuses a page opened with no referer.
     */
    public function installAddOn(string $zip): void
    {
        $admin = new Client(['base_uri' => $this->url, 'cookies' => true, 'headers' => ['Referer' => $this->url . '/']]);
        $moduleLoader = '/legacy/index.php?module=Administration&view=module&action=UpgradeWizard';

        $admin->get('/legacy/index.php?action=Login&module=Users');
        $admin->post('/legacy/index.php', ['form_params' => [
            'module' => 'Users',
            'action' => 'Authenticate',
            'return_module' => 'Users',
            'return_action' => 'Login',
            'user_name' => self::ADMIN_USER,
            'username_password' => self::ADMIN_PASSWORD,
            'Login' => 'Log In',
        ]]);

        $uploaded = (string) $admin->post($moduleLoader, ['multipart' => [
            ['name' => 'run', 'contents' => 'upload'],
            ['name' => 'upgrade_zip_escaped', 'contents' => ''],
            ['name' => 'upgrade_zip', 'contents' => fopen($zip, 'r'), 'filename' => basename($zip)],
        ]])->getBody();
        // The Module Loader lists the uploaded package in a script: name, id the Install button sends, id, type, ...
        preg_match("/var mti_data = \[\['[^']*', '([^']*)'/", $uploaded, $package) === 1
            || throw new \RuntimeException('the Module Loader did not list the uploaded package');

        $prepared = (string) $admin->post(
            '/legacy/index.php?module=Administration&view=module&action=UpgradeWizard_prepare',
            ['form_params' => ['install_file' => $package[1], 'mode' => 'Install', 'btn_mode' => 'Install']]
        )->getBody();
        $admin->post(
            '/legacy/index.php?module=Administration&view=module&action=UpgradeWizard_commit',
            ['form_params' => $this->commitFormFields($prepared)]
        );

        Docker::exec($this->containerId, ['test', '-f', self::ADD_ON_FILE]);
    }

    /**
     * Saves a subscription through its bean, as SuiteCRM's own save does: the key and the signing secret are encrypted
     * the way an encrypt field is stored, and the module's logic hooks are set. The values go in as base64 of JSON, so
     * no quote in an address or a key can break the script.
     *
     * @param list<string> $events
     */
    public function createSubscription(
        string $name,
        string $module,
        array $events,
        string $address,
        string $key,
        string $signingSecret,
        bool $active = true,
    ): string {
        $output = $this->php(
            <<<'PHP'
                $subscription = BeanFactory::newBean('KonnekWebhookSubscriptions');
                $subscription->name = $entered['name'];
                $subscription->module_name = $entered['module'];
                $subscription->events = encodeMultienumValue($entered['events']);
                $subscription->address = $entered['address'];
                $subscription->key_value = $entered['key'];
                $subscription->signing_secret = $entered['signingSecret'];
                $subscription->active = $entered['active'];
                $subscription->save();
                echo 'id=' . $subscription->id;
                PHP,
            compact('name', 'module', 'events', 'address', 'key', 'signingSecret', 'active')
        );

        return $this->idIn($output);
    }

    public function createLead(string $lastName, string $description = ''): string
    {
        return $this->createRecord('Leads', ['last_name' => $lastName, 'description' => $description]);
    }

    /** @param array<string, mixed> $fields */
    public function createRecord(string $module, array $fields): string
    {
        return $this->idIn($this->php(
            <<<'PHP'
                $record = BeanFactory::newBean($entered['module']);
                foreach ($entered['fields'] as $field => $value) {
                    $record->$field = $value;
                }
                $record->save();
                echo 'id=' . $record->id;
                PHP,
            compact('module', 'fields')
        ));
    }

    /**
     * Loads the record, as SuiteCRM's edit view does, changes these fields and saves it.
     *
     * @param array<string, string> $fields
     */
    public function updateRecord(string $module, string $id, array $fields): void
    {
        $this->php(
            <<<'PHP'
                $record = BeanFactory::getBean($entered['module'], $entered['id']);
                foreach ($entered['fields'] as $field => $value) {
                    $record->$field = $value;
                }
                $record->save();
                PHP,
            compact('module', 'id', 'fields')
        );
    }

    /**
     * Saves the record without loading it first: a bean that carries an id of a record that exists.
     *
     * @param array<string, string> $fields
     */
    public function saveRecordWithoutLoading(string $module, string $id, array $fields): void
    {
        $this->php(
            <<<'PHP'
                $record = BeanFactory::newBean($entered['module']);
                $record->id = $entered['id'];
                $record->new_with_id = false;
                foreach ($entered['fields'] as $field => $value) {
                    $record->$field = $value;
                }
                $record->save();
                PHP,
            compact('module', 'id', 'fields')
        );
    }

    public function deleteRecord(string $module, string $id): void
    {
        $this->php(
            "BeanFactory::getBean(\$entered['module'], \$entered['id'])->mark_deleted(\$entered['id']);",
            compact('module', 'id')
        );
    }

    /** Adds the related record to the record's relationship link (Contacts' "accounts", say), as the UI does. */
    public function link(string $module, string $id, string $link, string $relatedId): void
    {
        $this->php(
            <<<'PHP'
                $record = BeanFactory::getBean($entered['module'], $entered['id']);
                $record->load_relationship($entered['link']);
                $record->{$entered['link']}->add($entered['relatedId']);
                PHP,
            compact('module', 'id', 'link', 'relatedId')
        );
    }

    public function unlink(string $module, string $id, string $link, string $relatedId): void
    {
        $this->php(
            <<<'PHP'
                $record = BeanFactory::getBean($entered['module'], $entered['id']);
                $record->load_relationship($entered['link']);
                $record->{$entered['link']}->delete($entered['id'], $entered['relatedId']);
                PHP,
            compact('module', 'id', 'link', 'relatedId')
        );
    }

    /**
     * What an admin's Send again does for these failed deliveries, or for every failed one: queue them again and send
     * them in a process of their own (the add-on's controller runs these two calls).
     *
     * @param list<string>|null $ids
     */
    public function resendFailed(?array $ids = null): void
    {
        $this->php(
            <<<'PHP'
                require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';
                $queued = KonnekWebhooksDeliveries::requeue($entered['ids'] ?? KonnekWebhooksDeliveries::failedIds());
                if ($queued) {
                    KonnekWebhooksDeliveries::sendInBackground($queued);
                }
                PHP,
            compact('ids')
        );
    }

    /** What the subscription's Send test message button tells the admin. */
    public function sendTestMessage(string $subscriptionId): string
    {
        $output = $this->php(
            <<<'PHP'
                require_once 'custom/include/konnek_webhooks/KonnekWebhooksTestMessage.php';
                $subscription = BeanFactory::getBean('KonnekWebhookSubscriptions', $entered['subscriptionId']);
                echo 'result=' . KonnekWebhooksTestMessage::sendFor($subscription);
                PHP,
            compact('subscriptionId')
        );
        preg_match('/^result=(.*)$/m', $output, $match) === 1 || throw new \RuntimeException("no result in: $output");

        return $match[1];
    }

    /** Stops SuiteCRM's PHP from calling exec(), as a host that disables it does; every PHP started after this. */
    public function disableExec(): void
    {
        Docker::exec($this->containerId, ['sh', '-c', 'echo disable_functions=exec > ' . self::WITHOUT_EXEC_INI]);
    }

    public function enableExec(): void
    {
        Docker::exec($this->containerId, ['rm', '-f', self::WITHOUT_EXEC_INI]);
    }

    /**
     * Waits until the record's delivery is no longer Waiting, which a send that failed or succeeded ends, and answers
     * its status, reason code and HTTP status; the add-on sends in a process of its own after the save returned.
     *
     * @return array{status: string, reason_code: string, http_status: string}
     */
    public function awaitDelivery(string $recordId): array
    {
        $giveUp = microtime(true) + 30;
        do {
            $row = $this->sql(
                "SELECT status, reason_code, http_status FROM konnek_webhook_deliveries WHERE record_id = '$recordId'"
            );
            if ($row !== '' && !str_starts_with($row, "waiting\t")) {
                /** @var array{status: string, reason_code: string, http_status: string} $delivery */
                $delivery = array_combine(['status', 'reason_code', 'http_status'], explode("\t", $row));

                return $delivery;
            }
            usleep(50_000);
        } while (microtime(true) < $giveUp);

        throw new \RuntimeException("the delivery of $recordId was still '$row' after 30 s");
    }

    public function deliveryIdOf(string $recordId): string
    {
        return $this->sql("SELECT id FROM konnek_webhook_deliveries WHERE record_id = '$recordId'");
    }

    public function deliveryCount(): int
    {
        return (int) $this->sql('SELECT COUNT(*) FROM konnek_webhook_deliveries');
    }

    /** Waits until no background send runs, which also ends a key renewal that follows a send. */
    public function awaitNoSendInTheBackground(): void
    {
        Docker::exec(
            $this->containerId,
            ['timeout', '30', 'sh', '-c', 'while pgrep -f "send_delivery[.]php" > /dev/null; do sleep 0.02; done']
        );
    }

    /** Ends a background send that still waits for konnek, so that nothing waits out the add-on's timeout. */
    public function stopSendsInTheBackground(): void
    {
        Docker::exec($this->containerId, ['sh', '-c', 'pkill -f "send_delivery[.]php"; true']);
    }

    /** What a test made, rows, settings and all; a send still waiting for konnek is stopped first. */
    public function removeWhatTheTestMade(): void
    {
        $this->stopSendsInTheBackground();
        $this->sql(
            'DELETE FROM konnek_webhook_subscriptions; DELETE FROM konnek_webhook_deliveries;'
            . " DELETE FROM config WHERE category = 'konnek_webhooks';"
            . ' DELETE FROM leads; DELETE FROM leads_cstm; DELETE FROM contacts; DELETE FROM contacts_cstm;'
            . ' DELETE FROM accounts; DELETE FROM accounts_cstm; DELETE FROM accounts_contacts'
        );
    }

    /** Runs SQL as root against SuiteCRM's database and answers what it printed, without column names. */
    public function sql(string $sql): string
    {
        return trim(Docker::exec($this->dbContainerId, [
            'mariadb', '-uroot', '-p' . $this->dbPassword, $this->dbName, '-N', '-B', '-e', $sql,
        ]));
    }

    /**
     * Runs PHP in SuiteCRM's own process (the legacy entry point, the system user), as the web server user, so that
     * the files it writes are the ones Apache reads. $entered reaches the code as an array of that name. The code is
     * a file in the container: SuiteCRM dies on "Bad data" when the script it runs is named as "php -r" or a piped
     * script is ("Standard input code").
     *
     * @param array<string, mixed> $entered
     */
    private function php(string $code, array $entered): string
    {
        $enteredBase64 = base64_encode(json_encode($entered, JSON_THROW_ON_ERROR));
        $boot = <<<PHP
            <?php
            chdir('/var/www/html/public/legacy');
            define('sugarEntry', true);
            require_once 'include/entryPoint.php';
            \$GLOBALS['current_user'] = BeanFactory::newBean('Users');
            \$GLOBALS['current_user']->getSystemUser();
            \$entered = json_decode(base64_decode('$enteredBase64'), true);
            PHP;

        return Docker::exec(
            $this->containerId,
            ['sh', '-c', 'cat > /tmp/script.php && runuser -u www-data -- php /tmp/script.php'],
            60,
            $boot . "\n" . $code
        );
    }

    /**
     * What the Commit button sends: the hidden fields of the form the Install step answered with.
     *
     * @return array<string, string>
     */
    private function commitFormFields(string $page): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML($page);
        $fields = [];
        $inputs = (new \DOMXPath($document))->query("//form[contains(@action, 'UpgradeWizard_commit')]//input[@name]");
        foreach ($inputs === false ? [] : $inputs as $input) {
            if ($input instanceof \DOMElement) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }
        if ($fields === []) {
            throw new \RuntimeException('the Module Loader showed no Commit form: ' . strip_tags($page));
        }

        return $fields;
    }

    private function idIn(string $output): string
    {
        if (preg_match('/^id=([0-9a-f-]{36})$/m', $output, $match) !== 1) {
            throw new \RuntimeException("no id in what the script printed: $output");
        }

        return $match[1];
    }
}
