# Security

How the add-on keeps its keys, its messages and SuiteCRM safe. For people and coding agents who touch signing, secrets, SQL, screens or the background sender. Each rule names what enforces it, or says "review only" and why.

## What needs protecting

- The **key** and **signing secret** of each subscription. They let someone send messages to konnek as SuiteCRM.
- The **records** that leave SuiteCRM in each message.
- SuiteCRM itself: its database, its pages and its server shell.

## Signing and sending

| Rule | Enforced by |
|---|---|
| **Sign the exact bytes you send.** The signature is `sha256=` plus the lower-case hex HMAC-SHA256 of the raw body under the signing secret (`KonnekWebhooksSigner::signature`). `KonnekWebhooksSender::post` signs the same `$body` string it posts. | `tests/Integration/WebhookTestCase.php::assertSignedWith`, used by `LeadCreatedTest`, `ResendTest`, `KeyRenewalTest` |
| Every message carries `Authorization: Bearer <key>`, `Konnek-Signature` and `Konnek-Delivery-Id`. A resend keeps the delivery id and the body and uses the subscription's current key. | `ResendTest::testAResentDeliveryIsTheSameMessageSentWithTheCurrentKey` |
| **Compare a secret or a signature with `hash_equals`**, never `==` or `===`. The add-on receives no signature today; this binds code that will. | `phpstan.neon` includes `phpstan-strict-rules` (no `==`); that `hash_equals` is used is review only |
| **A renewal replaces key and signing secret together**, under a lock per address and key (`KonnekWebhooksKeyRenewal::renew`). If konnek refuses, the old keys stay and the next due delivery tries again. | `KeyRenewalTest` (both cases) |
| **Sending never holds up a save.** A message is queued, then sent by a detached CLI process (`KonnekWebhooksDeliveries::sendInBackground`). Every argument to `exec` goes through `escapeshellarg`. | `DeliveryOutcomeTest::testASlowKonnekDoesNotHoldUpTheSave`; the `escapeshellarg` rule is review only |
| **`exec` appears only in `sendInBackground`.** | review only: no tool bans a function by path |
| **The sender cannot be called over the web.** `send_delivery.php` answers 404 to any SAPI but `cli`. | review only |
| **A request has a timeout.** `CURLOPT_TIMEOUT` comes from `KonnekWebhooksSettings::timeoutSeconds()`; `KonnekWebhooksSettings::errors` accepts only 1 to 60 seconds. | `DeliveryOutcomeTest` (the `'answers after 3 s, wait 1 s'` row) |

## Updating the add-on

The **Update** button (`KonnekWebhooksUpdate::update`) makes SuiteCRM download code from GitHub and install it.

| Rule | Enforced by |
|---|---|
| **Only an administrator checks for or installs an update.** `action_check_update` and `action_update` start with `KonnekWebhooksAdministrator::only()`, behind the controller's `process`. | `UpdateCheckTest::testAUserWhoIsNoAdministratorCannotCheckOrUpdate` |
| **GitHub is asked only when the administrator clicks**, never when a screen opens. | `UpdateCheckTest::testTheSettingsShowTheInstalledVersionAndNoAnswerBeforeTheCheck` |
| **Only the version clicked is installed, and only while it is GitHub's latest release and newer than the installed one.** The download addresses come from GitHub's answer at the moment of the update, never from the form. | `UpdateRefusedTest` (rows "another version is the latest now", "the installed version is the latest") |
| **The zip is installed only when its SHA-256 equals the one in the release's `.sha256` file**, compared with `hash_equals`; a missing file or checksum installs nothing. | `UpdateRefusedTest` (the checksum and download rows) |
| **What the checksum does not do:** it catches a broken or swapped download, not a release published by someone who took over the GitHub account or its token, because the same account publishes the zip and its checksum. A signature with a key outside GitHub would; the maintainer chose the checksum. | review only: a decision |
| **A request to GitHub follows redirects to `https` only** and gives up after 30 seconds. | review only |
| **The update installs as the Module Loader does** (`PackageManager::performSetup` and `performInstall`, which runs SuiteCRM's package scan when it is switched on) and keeps one `upgrade_history` row, so that Uninstall stays offered. | `UpdateTest` |

## Secrets

| Rule | Enforced by |
|---|---|
| **Key and signing secret are `encrypt` fields** in `vardefs.php` (`'type' => 'encrypt'`, not `reportable`, not `audited`). A saved subscription never shows them again. | review only: nothing checks a vardef's type |
| **The edit form never sends a stored key or signing secret back to the browser.** Both inputs are empty, with the hint "Leave empty to keep the stored value." An empty entry keeps the stored value (`KonnekWebhookSubscription::keepStoredSecretsWhenEmpty`, run by the controller before its check and by `save`); a new subscription still needs both. | `SubscriptionFormTest::testTheEditFormOfAnAdministratorHoldsNeitherTheKeyNorTheSigningSecret`, `testAnEmptyKeyOrSigningSecretInTheEditFormKeepsTheStoredOne`, `testTheFormRefusesANewSubscriptionWithoutAKeyOrASigningSecret` |
| **The export file holds the keys and signing secrets in plain text, on purpose** (the other SuiteCRM encrypts them with a key of its own). `export_subscriptions.php` creates the file with mode 0600 before it writes a secret into it, and warns on stderr that the file holds live secrets. Import re-encrypts through the bean. | `SubscriptionBackupTest::testExportToAFileMakesItReadableByItsOwnerOnlyAndWarnsThatItHoldsSecrets` |
| **Export and import run on the server's command line only.** Each script answers 404 to any SAPI but `cli`, as `send_delivery.php` does. SuiteCRM's `.htaccess` also answers 403, but nginx reads none. | `SubscriptionBackupTest::testAScriptThatAWebServerHandsARequestAnswersNothingButNotFound` and `testSuiteCrmsWebServerRefusesABrowserRequestForAScript` |
| **`konnek-webhooks-settings.sh` puts PHP into SuiteCRM for the length of one run.** It uses a folder with a random name beside `konnek_webhooks`, runs the PHP as the owner of SuiteCRM's files, never writes the exported or imported file into SuiteCRM (export prints to the script, import reads the standard input), and deletes the folder on exit, on failure and on Ctrl-C. The PHP answers 404 to a web request while it is there. | `konnek-webhooks-settings_selftest.sh` (nothing left, also after a failing PHP); `SettingsScriptTest` |
| **A message never carries a secret.** `KonnekWebhooksPayload::isSent` leaves out `password` and `encrypt` fields, fields SuiteCRM marks `sensitive`, and non-database fields. | review only; `LeadCreatedTest` pins the field names of a lead with `tests/Integration/golden/lead_record_keys.json`, so a field that starts or stops being sent shows as a diff |
| **No secret in a log line, an error message, a delivery row or the screen.** A log line holds no key, no secret, no address query string and no message body. | review only |
| **No secret in the repository.** Test values are fake (`test-key`, `test-signing-secret`). gitleaks scans the working tree and every commit. | `bash scan-secrets.sh` (`.gitleaks.toml`: `useDefault = true`), `check.sh` step "scan-secrets", the pre-commit hook, and CI job `secrets`. See [BUILD_AND_RELEASE.md](BUILD_AND_RELEASE.md#secret-scan-and-the-pre-commit-hook) |
| **A secret that reached a commit is revoked first.** Rewriting history does not make it safe again. | review only: process |
| **No real address, key or customer data in tests, docs or screenshots.** | gitleaks catches key shapes; the rest is review only |

## Input and output

| Rule | Enforced by |
|---|---|
| **Every value in SQL is quoted or cast.** Strings go through `$db->quoted()`; numbers are cast to `int`; inserts use `insertParams`. Example: `$db->quoted($deliveryId)` in `KonnekWebhooksSender::send`. | review only: no tool reads SQL strings |
| **Every value in HTML is escaped** with `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')`, through the private `e()` of the view. | review only |
| **Request input is read in a controller or a view only**, and its type is checked before use (`is_string`, `is_array` in `KonnekWebhookDeliveriesController`). | `deptrac.yaml`: core has no edge to `RequestInput`; the type checks are `phpstan.neon` `level: max` |
| **Only an administrator reads or changes a subscription.** It is true for every path into SuiteCRM, and a role cannot widen it: the bean's `ACLAccess` answers true to an administrator only (SuiteCRM 8's GraphQL list, record and save, and the older screens' record views, save and delete ask it; a refused GraphQL list is SuiteCRM's own `No access to list` error), and the module's controller starts every action with `KonnekWebhooksAdministrator::only()` (`process`). GraphQL exists in SuiteCRM 8 only; in SuiteCRM 7.15 the older screens are the only ones. SuiteCRM's V8 API (`/legacy/Api/V8`, in SuiteCRM 7.15 `/Api/V8`) answers no module without a menu tab, and these have none (it refuses an administrator too). | `SubscriptionAccessTest` (a user with no role, per path: GraphQL list and record, the legacy list, detail view, edit form, new form, save and delete); review only for the V8 API |
| **Only an administrator reads or changes a delivery**, which names the subscription and the record, and holds the message body and the failure reason. The same two gates as for subscriptions: the bean's `ACLAccess` and the controller's `process`. | `DeliveryAccessTest` (a user with no role: the legacy list, list view, detail view, edit form, popup, export, send again, save and delete; GraphQL list, record and save) |
| **An action that sends a message or changes settings starts with `KonnekWebhooksAdministrator::only()`.** Examples: `action_send_test`, `action_save_settings`, `resend`. | review only: no tool lists the actions |
| **No `eval`.** | `phpmd.xml`: `EvalExpression` |
| **No `unserialize` of input.** Use `json_decode`. | review only |
| **A renewal saves what konnek handed out, with no check of the rest.** `KonnekWebhookSubscription::saveRenewedKeys` changes the key and the signing secret only and skips the form's rules, so a subscription stored before the rules applied to every save (an empty name, say) still gets its new key. It is the one save that skips them. | `KeyRenewalTest::testAKeyRenewalIsStoredInASubscriptionThatNoLongerPassesTheFormRules` |
| **A subscription's address starts with `http://` or `https://`, and a subscription has a name, a module, an event, a key and a signing secret.** `KonnekWebhooksSubscriptionForm::errors` checks it in the bean's `save`, so GraphQL and the import refuse what the edit form refuses (the controller checks first, to give the form its messages). | `SubscriptionFormTest::testAnAdministratorsInvalidSaveThroughGraphQlIsRefused` (SuiteCRM 8) and `testAnAdministratorsInvalidSaveThroughTheFormIsRefused`, `SubscriptionBackupTest` |
| **Every PHP file except `manifest.php` opens with the `sugarEntry` guard**, so it does nothing when called directly. | review only: no check looks for it |

## Dependencies

| Rule | Enforced by |
|---|---|
| The add-on has no runtime dependency. The zip holds `suitecrm-webhooks/`, the `LICENSE` and no `vendor/`. | `composer.json` `require` holds only `php`; `build-suitecrm-webhooks.sh` zips that folder and the `LICENSE` |
| No installed dev package has a known advisory. | `check.sh` step "composer audit": `composer audit --locked` |
| The manifest is valid and the lock file matches. | `check.sh` step "composer validate --strict" |
| `testcontainers/testcontainers` is pinned to an exact version because the package is young. | `composer.json`: `"testcontainers/testcontainers": "0.2.0"` |
