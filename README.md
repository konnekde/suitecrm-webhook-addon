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

## How to use it

This part is for SuiteCRM administrators. You do not need to write any code. Only an administrator can install
the add-on, test a connection and send messages again. The pictures show SuiteCRM 8.10 in English; the add-on
also comes with German texts.

### 1. Install the add-on

1. Download **[suitecrm-webhooks.zip](https://github.com/konnekde/suitecrm-webhook-addon/releases/latest/download/suitecrm-webhooks.zip)**
   (latest release). Older versions are on the [releases page](https://github.com/konnekde/suitecrm-webhook-addon/releases).
2. In SuiteCRM open **Admin**, then **Module Loader** (at the bottom of the Admin page, under *Admin Tools*).
   Click **Choose File**, pick the zip and click **Upload**.

   ![SuiteCRM's Module Loader with suitecrm-webhooks.zip chosen, before Upload is clicked](docs/screenshots/01-module-loader-upload.png)

3. SuiteCRM says the file has been uploaded and lists **konnek webhooks** with two buttons, **Install** and
   **Delete Package**. Click **Install**. (**Delete Package** only removes the uploaded zip from SuiteCRM again;
   nothing is installed.)

   ![The Module Loader after the upload: konnek webhooks is listed with an Install button](docs/screenshots/02-module-loader-install.png)

4. SuiteCRM asks "Ready To Install". Click **Commit**. When it says "Module Installed Successfully",
   click **Back to Module Loader**.

   ![The Ready To Install screen with the Commit and Cancel buttons](docs/screenshots/03-module-loader-commit.png)

5. **konnek webhooks** is now in the list of installed extensions at the top.

   ![The Module Loader's list of installed extensions, now showing konnek webhooks](docs/screenshots/04-module-loader-installed.png)

### 2. Find it in Admin

Admin now has a section called **konnek** with three entries. If you do not see it yet, reload the page.

![SuiteCRM's Admin page with the konnek section: Webhook subscriptions, Webhook deliveries and Webhook settings](docs/screenshots/05-admin-konnek-section.png)

- **Webhook subscriptions**: choose which records start a konnektor, and where konnek is.
- **Webhook deliveries**: see what was sent to konnek, why it failed, and send it again.
- **Webhook settings**: set how long to wait for konnek and how long failed messages are kept.

### 3. Tell SuiteCRM what to report: create a subscription

A *subscription* says: "when this happens to records of this module, send a message to this konnek address."
You can have as many as you like, also several for the same module; each one sends its own message.

You need three values from konnek: the **address**, the **key** and the **signing secret**. konnek gives you
them when you connect SuiteCRM as a source of a konnektor (it calls this source **Other software**). konnek shows
the key and the signing secret only once, so open the SuiteCRM form first and paste each value straight in.

1. Open **Admin › konnek › Webhook subscriptions**. While there is none, the list says so.

   ![The Webhook subscriptions list while empty: "No subscriptions yet", with the Create link above it](docs/screenshots/06-subscriptions-empty.png)

2. Click **Create** and fill in the form:

   - **Name**: anything that tells you what it is for, such as `New leads`. konnek receives it with every message.
   - **Module**: the kind of record, such as Leads or Contacts. The list shows the modules of SuiteCRM's menu.
   - **Events**: what should send a message. Pick one or more; hold Ctrl (Cmd on a Mac) to pick several.
     - **Created**: a new record was saved for the first time.
     - **Updated**: a record was saved again. *It is sent each time SuiteCRM saves the record*, even if nothing in it changed.
     - **Deleted**: a record was deleted. The message carries the record as it was just before.
     - **Linked** and **Unlinked**: the record was connected to another one, or that connection was removed. A
       contact added to a company is one example; choosing a company in a contact's company field links them too.
       *If you subscribe both linked modules, one link sends two messages*: a subscription for Contacts and one for
       Accounts each send one when you add a contact to a company.
   - **konnek address**: the address konnek showed you. It must start with `http://` or `https://`.
   - **Key** and **Signing secret**: the two other values from konnek. SuiteCRM shows them as dots and
     keeps them encrypted.
   - **Active**: ticked for a new subscription. Untick it later to pause the subscription without deleting it.

   ![The new subscription form filled in: New leads, module Leads, events Created and Updated, the konnek address, and the key and signing secret as dots](docs/screenshots/07-subscription-form.png)

3. Click **Save**. If something is missing, SuiteCRM says so under the field and keeps everything you typed:
   *"Required."*, *"Tick at least one event."* or *"Enter the address konnek showed you, starting with http:// or https://."*

   The saved subscription shows its name, module, events, address and whether it is active. It never shows the
   key and the signing secret again.

   ![The saved subscription New leads, with its module, events and address, and the Send test message button above it](docs/screenshots/08-subscription-saved.png)

4. Use **Actions** on the subscription's page to **Edit** or **Delete** it. Changes count for the next message. Back in
   **Webhook subscriptions** the list shows all of them.

   ![The Webhook subscriptions list with one subscription, New leads, for Leads with the events Created and Updated](docs/screenshots/11-subscriptions-list.png)

The add-on watches a module only while it has an active subscription. A module with none is not touched.

### 4. Check the connection: Send test message

Open the saved subscription and click **Send test message**. SuiteCRM sends one message to konnek right away
and shows konnek's answer above the subscription.

![A saved subscription after Send test message: "konnek accepted the test message."](docs/screenshots/09-test-message-accepted.png)

If konnek does not take it, SuiteCRM shows the reason instead. Here konnek refused the key or the signing secret:

![A saved subscription after Send test message: "konnek did not accept the key or signing secret. Create new keys in konnek and paste them here."](docs/screenshots/10-test-message-refused.png)

The test message is an ordinary message with the event `test` and no record. It is not listed in Webhook
deliveries. The reasons you can get are the same as in [When a message fails](#7-when-a-message-fails-and-sending-it-again).
Test again after you fixed something, for example right after you saved a new key.

### 5. What happens when a record changes

From now on, each event you picked sends one message to konnek. You do not have to do anything.
Saving a record in SuiteCRM never waits for konnek: SuiteCRM sends the message in the background.

Try it: create a lead the way you always do.

![A new lead, Anna Berg, saved in SuiteCRM](docs/screenshots/12-lead-created.png)

Then open **Admin › konnek › Webhook deliveries**. The list shows every message, newest first, 50 to a page
(**Next** and **Previous** turn the pages). Each row has the **Time**, the **Subscription**, the **Module**, the
**Event**, the **Record** (a link to it, unless it was deleted), the **Status** and, for a failed one, the
**Reason**. The status is **Waiting** while SuiteCRM is still sending, then **Sent** or **Failed**. **Failed** and
**Sent** above the list show only those; **All** shows everything again.

![Webhook deliveries with one message: the subscription New leads, event Created, record Anna Berg, status Sent](docs/screenshots/13-deliveries-sent.png)

What each event sends:

| Event | When | What konnek gets besides the record |
|---|---|---|
| `created` | a record is saved for the first time | nothing more |
| `updated` | a record is saved again | nothing more |
| `deleted` | a record is deleted | the record as it was just before |
| `linked` | a record is connected to another | which module and record it was connected to, and the name of the connection |
| `unlinked` | such a connection is removed | the same |

Every message holds: the `event`, the `module`, the `record_id`, when it happened (`occurred_at`, in UTC), the
name of the `subscription`, and the `record` with every field SuiteCRM may hand out, by SuiteCRM's field names
such as `last_name` or `phone_work`. A message about a link also holds `related_module`, `related_id` and
`relationship`, for example `Accounts`, its id and `accounts_contacts`. Fields that hold a password, an encrypted
value or anything else SuiteCRM marks as sensitive are never sent.

The message is signed, and each one has its own `Konnek-Delivery-Id`, so konnek can tell when it gets the same
message twice.

### 6. Keys renew themselves

You do not have to do anything about the key. When konnek tells SuiteCRM, in its answer to a message, that the
key is due for renewal, the add-on asks konnek for a new key and signing secret by itself and stores them in
every subscription that held the old key for that address. Nobody pastes anything. If konnek does not hand
out new keys that time, the old ones stay and the add-on asks again when konnek next says the key is due.

Only if a key stops working for another reason, such as konnek having replaced it, do messages start to fail with
*"konnek did not accept the key or signing secret"*. Then paste the new key and signing secret from konnek into the
subscription and send the failed messages again.

### 7. When a message fails, and sending it again

A message konnek does not take is marked **Failed**, with the reason next to it. SuiteCRM does not try again by
itself. In the picture konnek refused the key, so the message to Tom Weber's new lead failed.

When something failed, Admin shows it next to the entry: **Webhook deliveries (1 failed)**. Reload the Admin page
if the number is not there yet.

![SuiteCRM's Admin page: the konnek section reads "Webhook deliveries (1 failed)"](docs/screenshots/14-admin-failed-count.png)

Open it. The failed row says why, and has a **Send again** button.

![Webhook deliveries with one Failed row and its reason, "konnek did not accept the key or signing secret. Create new keys in konnek and paste them here.", and a Send again button](docs/screenshots/15-deliveries-failed.png)

The reasons, and what to do:

| Reason | What to do |
|---|---|
| *konnek did not accept the key or signing secret. Create new keys in konnek and paste them here.* | The key or signing secret is wrong, or konnek replaced them. Paste the current values into the subscription. |
| *konnek could not be reached at this address. Check the konnek address in the subscription.* | The address is mistyped, or konnek did not answer or does not know the address. Check the subscription's address. |
| *konnek did not answer within 10 seconds.* | konnek was too slow. Send again; if it keeps happening, let SuiteCRM wait longer in [Webhook settings](#8-settings). |
| *konnek received the message, but the konnektor could not take it. Check the input mapping and the input schema in konnek.* | The message does not fit what the konnektor expects. Fix it in konnek, then send again. |
| *The record is too large for konnek.* | The record holds more than konnek takes in one message. Sending it again fails the same way. |
| *konnek received too many messages at once. Send again in a minute.* | Many records changed at the same moment. Wait a minute and send again. |
| *konnek answered with an error (code 500).* | Something went wrong at konnek. The code is the one konnek answered. Send again later. |
| *SuiteCRM could not send this message in the background.* | Your server does not let PHP start the background sender (`exec()` is switched off), or a send was cut off. Ask whoever runs your SuiteCRM. |
| *The subscription was deleted.* | The message cannot be sent again. |

After you fixed the cause, send the failed messages again:

- **Send again** on a row sends that one.
- Tick several rows and click **Send selected again**.
- **Send all failed again** asks first ("Send 23 failed deliveries again?") and then sends every failed one.

The list then says *"Sending again. Reload the list to see the result."* and shows the message as **Waiting**.

![Webhook deliveries right after Send again: the message reads Waiting, and the list says "Sending again. Reload the list to see the result."](docs/screenshots/16-deliveries-sending-again.png)

Reload the list. When konnek takes the message, it reads **Sent**.

![Webhook deliveries after the reload: all three messages read Sent](docs/screenshots/17-deliveries-sent-again.png)

SuiteCRM sends the oldest first, to the subscription's *current* address with its *current* key and signing
secret, so keys you pasted in the meantime are used. It is the same message with the same `Konnek-Delivery-Id`, so a
message konnek had already accepted is not accepted a second time. Failed messages of a subscription you deleted
cannot be sent again.

### 8. Settings

**Admin › konnek › Webhook settings** has two settings:

- **Wait for konnek at most (seconds)**: 10 unless you change it, from 1 to 60. If konnek takes longer, the
  message is marked Failed; you can send it again.
- **Keep failed deliveries for (days)**: 90 unless you change it, from 1 to 3650. Failed messages older than this
  are deleted and can no longer be sent again. Sent messages are kept 30 days.

A value out of range is not saved; SuiteCRM says *"Enter a whole number from 1 to 60."* (or the range of the
setting you got wrong), and neither value is saved until both are right.

![Webhook settings: wait for konnek at most 10 seconds, keep failed deliveries for 90 days, and a Save button](docs/screenshots/18-settings.png)

### 9. Remove the add-on

1. Open **Admin › Module Loader**, find **konnek webhooks** in the list of installed extensions and click **Uninstall**.
2. SuiteCRM says "Ready To Uninstall". Click **Commit**.

![The Ready To Uninstall screen with the Commit and Cancel buttons](docs/screenshots/19-module-loader-uninstall.png)

SuiteCRM then sends no more messages. **Uninstalling deletes the add-on's data without asking**: the add-on's
tables are removed, so every subscription (with its key and signing secret) and the whole delivery list are gone.
Disconnect the source in konnek as well, so that its key stops working.

## Build it yourself

`bash build-suitecrm-webhooks.sh` writes `target/suitecrm-webhooks.zip`.
`bash build-suitecrm-webhooks_selftest.sh` checks the build script.

## Contributing

The engineering rules (modules, code style, testing, security, build and release) are in
[AGENTS.md](AGENTS.md) and `docs/dev/`. Each rule says which check enforces it.

`bash check.sh` runs every check in about 20 seconds: Composer validation and audit, a PHP 8.2 lint,
PHP-CS-Fixer (PER coding style), PHPStan (highest level, strict rules), PHPMD and cognitive complexity,
deptrac (module boundaries), shellcheck, the secret scan and the script selftests. Only Docker is needed.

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

### Screenshots

`bash make-screenshots.sh` takes the pictures of [How to use it](#how-to-use-it) again: a real browser (Playwright's
Chromium, in Docker) walks through the add-on in a real SuiteCRM 8, with the same MockServer standing in for konnek,
and writes the PNG files to `docs/screenshots/`. It installs the add-on in the Module Loader, so those pictures are
real too. Only Docker is needed. It is not part of the default test run. Commit the new pictures when the add-on's
screens change.

## Release

Releases happen on their own. Every merge to `main` runs the build, the secret scan and the tests; when all
pass, the commit messages since the last release decide the next version
([semantic versioning](https://semver.org), `major.minor.patch`, from
[Conventional Commits](https://www.conventionalcommits.org)):

| Commits since the last release | Next version |
|---|---|
| `feat!:` / `fix!:` or a `BREAKING CHANGE:` footer | major (`2.0.0`) |
| `feat:` | minor (`1.1.0`) |
| `fix:` | patch (`1.0.1`) |
| only `docs:`, `chore:`, `test:`, `ci:`, `refactor:` … | no release |

`main` only takes pull requests, so a release commits nothing. It writes the version and today's date
into `suitecrm-webhooks/manifest.php` of its own checkout only, builds the zip from it, and creates the tag
`vX.Y.Z` and a [GitHub release](https://github.com/konnekde/suitecrm-webhook-addon/releases) with the zip and
generated release notes. The first release is `1.0.0`. In the repository `manifest.php` keeps the
placeholder version `0.0.0`, so a zip you build yourself says `0.0.0`.
`bash release-bump_selftest.sh` and `bash release-version_selftest.sh` check the version logic.

## License

Apache License 2.0, see [LICENSE](LICENSE).
