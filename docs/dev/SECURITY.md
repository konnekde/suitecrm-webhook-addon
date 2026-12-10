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

## Secrets

| Rule | Enforced by |
|---|---|
| **Key and signing secret are `encrypt` fields** in `vardefs.php` (`'type' => 'encrypt'`, not `reportable`, not `audited`). The form shows them as dots. A saved subscription never shows them again. | review only: nothing checks a vardef's type |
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
| **An action that sends a message or changes settings starts with `KonnekWebhooksAdministrator::only()`.** Examples: `action_send_test`, `action_save_settings`, `resend`. | review only: no tool lists the actions |
| **No `eval`.** | `phpmd.xml`: `EvalExpression` |
| **No `unserialize` of input.** Use `json_decode`. | review only |
| **A subscription's address starts with `http://` or `https://`.** `KonnekWebhooksSubscriptionForm::errors` checks it before save. | review only |
| **Every PHP file except `manifest.php` opens with the `sugarEntry` guard**, so it does nothing when called directly. | review only: no check looks for it |

## Dependencies

| Rule | Enforced by |
|---|---|
| The add-on has no runtime dependency. The zip holds `suitecrm-webhooks/` and no `vendor/`. | `composer.json` `require` holds only `php`; `build-suitecrm-webhooks.sh` zips that folder |
| No installed dev package has a known advisory. | `check.sh` step "composer audit": `composer audit --locked` |
| The manifest is valid and the lock file matches. | `check.sh` step "composer validate --strict" |
| `testcontainers/testcontainers` is pinned to an exact version because the package is young. | `composer.json`: `"testcontainers/testcontainers": "0.2.0"` |
