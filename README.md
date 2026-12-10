# konnek webhooks for SuiteCRM

Start a konnektor in [konnek](https://konnek.de/en/contact/) whenever something happens to a record in SuiteCRM.

The add-on watches the modules you pick (Accounts, Contacts, Leads, Cases, …) for five events:
**created**, **updated**, **deleted**, **linked** and **unlinked**. For each one it sends a JSON
message with the whole record to your konnek address.

- **Only what you ask for.** Logic hooks are added only to modules that have an active subscription.
- **Doesn't slow SuiteCRM down.** Each message goes into a queue and is sent by a background PHP process.
- **Signed and authenticated.** Every message carries a `Bearer` key and a `Konnek-Signature` HMAC-SHA256
  header. Each one also has its own `Konnek-Delivery-Id`, so if a message is sent twice konnek accepts it only once.
- **Keys renew themselves.** When konnek asks for a new key, the add-on fetches it and stores it.
- **Failures you can see.** Admin › konnek › Webhook deliveries lists every failed message with a reason
  (timeout, refused, too large, unreachable, …). You can send it again with one click.
- **Passwords stay out.** Password, encrypted and sensitive fields are never sent.

Requires SuiteCRM 8 (Community Edition), with PHP `curl` and `exec()` enabled.

## Install

1. Download the add-on: **[suitecrm-webhooks.zip](https://github.com/konnekde/suitecrm-webhook-addon/releases/latest/download/suitecrm-webhooks.zip)**
   (latest release). Older versions are on the [releases page](https://github.com/konnekde/suitecrm-webhook-addon/releases).
2. In SuiteCRM open Admin › Module Loader, upload the zip, then click Install and Commit.
3. Admin now has a **konnek** section with Webhook subscriptions, Webhook deliveries and Webhook settings.

## Build it yourself

`bash build-suitecrm-webhooks.sh` writes `target/suitecrm-webhooks.zip`.
`bash build-suitecrm-webhooks_selftest.sh` checks the build script.

## Tests

`bash run-integration-tests.sh` installs the add-on through the Module Loader of a real SuiteCRM 8, with
a MockServer standing in for konnek. It then checks every message the add-on sends (or must not send): the
events, headers and signature, konnek's answers, sending again, key renewal and the test message. Only
Docker is needed; PHPUnit and testcontainers-php run in a container of their own.

`bash scan-secrets.sh` runs [gitleaks](https://github.com/gitleaks/gitleaks) over every commit and the
working tree. It uses a local `gitleaks` if you have one, otherwise its Docker image.

A pre-commit hook runs the same scan on what you are about to commit and stops the commit if it finds a
secret. Switch it on once per clone:

```bash
ln -sf ../../.githooks/pre-commit .git/hooks/pre-commit
```

Every push to `main` also scans for secrets, runs these tests and builds the zip on GitHub Actions; it is attached to the run as an artifact.

## Release

Versions follow [semantic versioning](https://semver.org): `major.minor.patch`.

1. Open **Actions › release › Run workflow** on `main`.
2. Pick what to raise: **patch** (fixes), **minor** (new features that keep working with existing setups) or
   **major** (changes an existing setup has to adapt to).
3. The workflow writes the new version and today's date into `suitecrm-webhooks/manifest.php`, commits and
   tags `vX.Y.Z` on `main`, builds the zip and publishes it as a
   [release](https://github.com/konnekde/suitecrm-webhook-addon/releases) with generated release notes.

The first run releases the version already in `manifest.php`; later runs raise the highest `vX.Y.Z` tag.
`bash release-version_selftest.sh` checks the version logic.
