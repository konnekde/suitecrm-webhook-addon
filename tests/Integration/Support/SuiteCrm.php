<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use GuzzleHttp\Client;

/** The SuiteCRM container as the tests use it: installed, administered over HTTP, driven by PHP run inside it. */
final class SuiteCrm
{
    private const ADMIN_USER = 'admin';
    private const ADMIN_PASSWORD = 'Admin-password-1';
    private const WITHOUT_EXEC_INI = '/usr/local/etc/php/conf.d/zz-konnek-without-exec.ini';
    private const ADD_ON_SCRIPTS = '/custom/include/konnek_webhooks/';
    private const MODULE_LOADER = '/index.php?module=Administration&view=module&action=UpgradeWizard';
    private const ADD_ON_FILE = '/custom/Extension/modules/Administration/Ext/Administration/konnek_webhooks.php';

    public function __construct(
        private string $containerId,
        private string $dbContainerId,
        private string $url,
        private string $dbPassword,
        private string $dbName,
        private Layout $layout,
    ) {}

    /** The Docker container SuiteCRM runs in, as an administrator names it to docker exec. */
    public function containerId(): string
    {
        return $this->containerId;
    }

    /** What an administrator would find left in SuiteCRM's legacy folder by the settings script: the names, if any. */
    public function leftByTheSettingsScript(): string
    {
        return trim(Docker::exec($this->containerId, ['find', $this->layout->folder(), '-name', 'konnek_settings_*']));
    }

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

    /** SuiteCRM's own installer without its screens, which writes the database schema and config.php. */
    public function install(string $dbHost): void
    {
        match ($this->layout) {
            Layout::SuiteCrm7 => $this->installSilently($dbHost),
            Layout::SuiteCrm8 => $this->installOnTheConsole($dbHost),
        };
        Docker::exec($this->containerId, ['grep', '-q', "'installer_locked' => true", $this->layout->folder() . '/config.php']);
    }

    /**
     * Installs an add-on zip the way an administrator does, in Admin -> Module Loader: signs in on the legacy login
     * form, uploads the zip, presses Install and then Commit. SuiteCRM refuses a page opened with no referer.
     */
    public function installAddOn(string $zip): void
    {
        $admin = $this->signIn();
        $uploaded = (string) $admin->post($this->layout->urlPath() . self::MODULE_LOADER, ['multipart' => [
            ['name' => 'run', 'contents' => 'upload'],
            ['name' => 'upgrade_zip_escaped', 'contents' => ''],
            ['name' => 'upgrade_zip', 'contents' => fopen($zip, 'r'), 'filename' => basename($zip)],
        ]])->getBody();
        // The Module Loader lists the uploaded package in a script: name, id the Install button sends, id, type, ...
        preg_match("/var mti_data = \[\['[^']*', '([^']*)'/", $uploaded, $package) === 1
            || throw new \RuntimeException('the Module Loader did not list the uploaded package');

        $prepared = (string) $admin->post(
            $this->layout->urlPath() . '/index.php?module=Administration&view=module&action=UpgradeWizard_prepare',
            ['form_params' => ['install_file' => $package[1], 'mode' => 'Install', 'btn_mode' => 'Install']]
        )->getBody();
        $admin->post(
            $this->layout->urlPath() . '/index.php?module=Administration&view=module&action=UpgradeWizard_commit',
            ['form_params' => $this->commitFormFields($prepared)]
        );

        Docker::exec($this->containerId, ['test', '-f', $this->layout->folder() . self::ADD_ON_FILE]);
    }

    /**
     * Whether the Module Loader's list of installed extensions offers Uninstall for the package of that name: SuiteCRM
     * marks a package it can no longer uninstall (its file is gone) UNINSTALLABLE, in the second column of the row.
     */
    public function uninstallIsOffered(string $packageName): bool
    {
        $page = (string) $this->signIn()->get($this->layout->urlPath() . self::MODULE_LOADER)->getBody();
        preg_match("/var mti_installed_data = \[(.*?)\]\s*;/s", $page, $installed) === 1
            || throw new \RuntimeException('the Module Loader listed no installed extensions');
        preg_match('/\[\'' . preg_quote($packageName, '/') . "', '([^']*)'/", $installed[1], $row) === 1
            || throw new \RuntimeException("the Module Loader does not list $packageName as installed");

        return $row[1] !== 'UNINSTALLABLE';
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

    /**
     * A user who is no administrator and holds no role, as an administrator adds one in Admin > Users. It is gone after
     * the test (removeWhatTheTestMade).
     */
    public function createUser(string $name, string $password): void
    {
        $this->php(
            <<<'PHP'
                $user = BeanFactory::newBean('Users');
                $user->user_name = $entered['name'];
                $user->last_name = $entered['name'];
                $user->status = 'Active';
                $user->is_admin = 0;
                $user->employee_status = 'Active';
                $user->user_hash = User::getPasswordHash($entered['password']);
                $user->system_generated_password = 0;
                $user->save();
                PHP,
            compact('name', 'password')
        );
    }

    /** A browser's place for the administrator, or for a user createUser made. */
    public function signedInAs(string $user, string $password): Session
    {
        return new Session($this->url, $this->layout->urlPath(), $user, $password);
    }

    public function administrator(): Session
    {
        return $this->signedInAs(self::ADMIN_USER, self::ADMIN_PASSWORD);
    }

    /** Whether SuiteCRM has been told to call the add-on after a save of a record of this module. */
    public function watches(string $module): bool
    {
        $hooks = $this->layout->folder() . '/custom/modules/' . $module . '/logic_hooks.php';

        return Docker::run($this->containerId, ['grep', '-qs', 'KonnekWebhooksDispatcher', $hooks])['code'] === 0;
    }

    public function subscriptionCount(): int
    {
        return (int) $this->sql('SELECT COUNT(*) FROM konnek_webhook_subscriptions WHERE deleted = 0');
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

    /** Makes the add-on ask this MockServer, in GitHub's place, for its latest release; the test's cleanup undoes it. */
    public function takeReleasesFrom(MockServer $gitHub): void
    {
        $url = $gitHub->url(MockServer::LATEST_RELEASE);
        $this->sql("INSERT INTO config (category, name, value) VALUES ('konnek_webhooks', 'releases_url', '$url')");
    }

    /** The versions of the add-on the Module Loader lists as installed, oldest first. */
    public function installedVersions(): string
    {
        return $this->sql(
            "SELECT GROUP_CONCAT(version ORDER BY date_entered) FROM upgrade_history WHERE id_name = 'konnek_webhooks' AND status = 'installed'"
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

    /**
     * Runs one of the add-on's command line scripts as an administrator does on the server: PHP as the web server
     * user, with these arguments, and answers its exit code and what it printed on each stream.
     *
     * @param list<string> $arguments
     *
     * @return array{code: int, output: string, error: string}
     */
    public function runAddOnScript(string $script, array $arguments = [], ?string $stdin = null): array
    {
        return Docker::run($this->containerId, ['php', $this->layout->folder() . self::ADD_ON_SCRIPTS . $script, ...$arguments], 'www-data', $stdin);
    }

    /** Puts a file in the container that the web server user owns, as an administrator copies one to the server. */
    public function putFile(string $path, string $contents): void
    {
        Docker::exec($this->containerId, ['sh', '-c', 'cat > "$0" && chmod 644 "$0" && chown www-data "$0"', $path], 60, $contents);
    }

    public function fileContents(string $path): string
    {
        return Docker::exec($this->containerId, ['cat', $path]);
    }

    /** The permissions of a file as chmod writes them (600). */
    public function fileMode(string $path): string
    {
        return trim(Docker::exec($this->containerId, ['stat', '-c', '%a', $path]));
    }

    /**
     * What a browser gets for this path of SuiteCRM's legacy folder: its status and body.
     *
     * @return array{status: int, body: string}
     */
    public function webGet(string $path): array
    {
        $response = (new Client(['base_uri' => $this->url, 'http_errors' => false]))->get($this->layout->urlPath() . $path);

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    /**
     * What a request gets that PHP's own web server answers, with SuiteCRM's legacy folder as its root: that server
     * knows no .htaccess, so the script is what answers.
     *
     * @return array{status: int, body: string}
     */
    public function getFromPhpWebServer(string $path): array
    {
        $printed = Docker::exec($this->containerId, ['sh', '-c', implode(' ', [
            'php -S 127.0.0.1:8081 -t ' . $this->layout->folder() . ' > /dev/null 2>&1 & server=$!;',
            'sleep 1; curl -s -w "%{http_code}" http://127.0.0.1:8081$0; kill $server',
        ]), $path]);

        return ['status' => (int) substr($printed, -3), 'body' => substr($printed, 0, -3)];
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
            . ' DELETE FROM accounts; DELETE FROM accounts_cstm; DELETE FROM accounts_contacts;'
            . " DELETE FROM users WHERE id <> '1'; DELETE FROM user_preferences WHERE assigned_user_id <> '1'"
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
        $folder = $this->layout->folder();
        $boot = <<<PHP
            <?php
            chdir('$folder');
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

    private function installOnTheConsole(string $dbHost): void
    {
        Docker::exec($this->containerId, [
            'runuser', '-u', 'www-data', '--', 'php', '/var/www/html/bin/console', 'suitecrm:app:install',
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
    }

    /** SuiteCRM 7 has no console installer: install.php takes its answers from config_si.php, over HTTP. */
    private function installSilently(string $dbHost): void
    {
        $answers = $this->layout->folder() . '/config_si.php';
        $this->putFile($answers, '<?php $sugar_config_si = ' . var_export([
            'setup_site_url' => $this->url,
            'setup_site_admin_user_name' => self::ADMIN_USER,
            'setup_site_admin_password' => self::ADMIN_PASSWORD,
            'setup_system_name' => 'SuiteCRM',
            'setup_db_type' => 'mysql',
            'setup_db_host_name' => $dbHost,
            'setup_db_database_name' => $this->dbName,
            'setup_db_create_database' => true,
            'setup_db_drop_tables' => false,
            'setup_db_create_sugarsales_user' => false,
            'setup_db_admin_user_name' => 'root',
            'setup_db_admin_password' => $this->dbPassword,
            'setup_db_sugarsales_user' => 'root',
            'setup_db_sugarsales_password' => $this->dbPassword,
            'demoData' => 'no',
            'default_language' => 'en_us',
        ], true) . ';');
        $this->webGet('/install.php?goto=SilentInstall&cli=true');
        Docker::exec($this->containerId, ['rm', $answers]);
    }

    /** A client signed in as the administrator, on the legacy login form. SuiteCRM refuses a page opened with no referer. */
    private function signIn(): Client
    {
        return $this->administrator()->legacy();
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
