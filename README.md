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

## Requirements

| | Supported | Tested with |
|---|---|---|
| **SuiteCRM 8** (Community Edition) | every version of the add-on | SuiteCRM 8.10.2 |
| **SuiteCRM 7.15** (Community Edition) | version 1.4.0 of the add-on or newer | SuiteCRM 7.15.2 |

Both need PHP 8.2 or newer, with `curl` and `exec()` enabled. SuiteCRM 7.14 and older are not supported: the Module
Loader refuses the add-on there.

**SuiteCRM 7.15?** [Install the add-on in SuiteCRM 7.15](docs/INSTALL_SUITECRM_7.md) shows the installation with its own
pictures.

## How to use it

This part is for SuiteCRM administrators. You do not need to write any code. Only an administrator can install
the add-on, see or change subscriptions, see the deliveries, test a connection and send messages again.

Every step is the same in SuiteCRM 8 and SuiteCRM 7.15, and so are the messages konnek gets. The pictures show
SuiteCRM 8.10 in English; in SuiteCRM 7.15 the menu around the screens looks different, and Admin is a list instead of
cards. The add-on also comes with German texts.

### 1. Install the add-on

These are the steps in SuiteCRM 8. For SuiteCRM 7.15 see [its own page](docs/INSTALL_SUITECRM_7.md), then go on with
[Create a subscription](#3-tell-suitecrm-what-to-report-create-a-subscription).

1. Download **suitecrm-webhooks-X.Y.Z.zip** (X.Y.Z is the version) from the
   [latest release](https://github.com/konnekde/suitecrm-webhook-addon/releases/latest). Older versions are on the
   [releases page](https://github.com/konnekde/suitecrm-webhook-addon/releases).
2. In SuiteCRM open **Admin**, then **Module Loader** (at the bottom of the Admin page, under *Admin Tools*).
   Click **Choose File**, pick the zip and click **Upload**.

   ![SuiteCRM's Module Loader with the add-on's zip chosen, before Upload is clicked](docs/screenshots/01-module-loader-upload.png)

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
     keeps them encrypted. Only administrators can see or open subscriptions; no other user can, whatever role
     they have.
   - **Active**: ticked for a new subscription. Untick it later to pause the subscription without deleting it.

   ![The new subscription form filled in: New leads, module Leads, events Created and Updated, the konnek address, and the key and signing secret as dots](docs/screenshots/07-subscription-form.png)

3. Click **Save**. If something is missing, SuiteCRM says so under the field and keeps what you typed, except the key and
   the signing secret, which you paste again: *"Required."*, *"Tick at least one event."* or *"Enter the address konnek
   showed you, starting with http:// or https://."*

   The saved subscription shows its name, module, events, address and whether it is active. It never shows the
   key and the signing secret again.

   ![The saved subscription New leads, with its module, events and address, and the Send test message button above it](docs/screenshots/08-subscription-saved.png)

4. Use **Actions** on the subscription's page to **Edit** or **Delete** it. Changes count for the next message.
   The edit form never shows the key and the signing secret again: both fields are empty. **Leave them empty to keep
   the stored values**; type into one only to replace it.

   ![The edit form of the saved subscription: Key and Signing secret are empty, each with the hint "Leave empty to keep the stored value."](docs/screenshots/09-subscription-edit-form.png)

   Back in **Webhook subscriptions** the list shows all of them.

   ![The Webhook subscriptions list with one subscription, New leads, for Leads with the events Created and Updated](docs/screenshots/12-subscriptions-list.png)

The add-on watches a module only while it has an active subscription. A module with none is not touched.

### 4. Check the connection: Send test message

Open the saved subscription and click **Send test message**. SuiteCRM sends one message to konnek right away
and shows konnek's answer above the subscription.

![A saved subscription after Send test message: "konnek accepted the test message."](docs/screenshots/10-test-message-accepted.png)

If konnek does not take it, SuiteCRM shows the reason instead. Here konnek refused the key or the signing secret:

![A saved subscription after Send test message: "konnek did not accept the key or signing secret. Create new keys in konnek and paste them here."](docs/screenshots/11-test-message-refused.png)

The test message is an ordinary message with the event `test` and no record. It is not listed in Webhook
deliveries. The reasons you can get are the same as in [When a message fails](#7-when-a-message-fails-and-sending-it-again).
Test again after you fixed something, for example right after you saved a new key.

### 5. What happens when a record changes

From now on, each event you picked sends one message to konnek. You do not have to do anything.
Saving a record in SuiteCRM never waits for konnek: SuiteCRM sends the message in the background.

Try it: create a lead the way you always do.

![A new lead, Anna Berg, saved in SuiteCRM](docs/screenshots/13-lead-created.png)

Then open **Admin › konnek › Webhook deliveries** (only administrators can see it: it names the records that were sent). The list shows every message, newest first, 50 to a page
(**Next** and **Previous** turn the pages). Each row has the **Time**, the **Subscription**, the **Module**, the
**Event**, the **Record** (a link to it, unless it was deleted), the **Status** and, for a failed one, the
**Reason**. The status is **Waiting** while SuiteCRM is still sending, then **Sent** or **Failed**. To see fewer,
pick a **Status**, an **Event** or both above the list and click **Filter**; for example **Failed** shows only the
messages that failed. **Show all** shows everything again.

![Webhook deliveries with one message: the subscription New leads, event Created, record Anna Berg, status Sent](docs/screenshots/14-deliveries-sent.png)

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

![SuiteCRM's Admin page: the konnek section reads "Webhook deliveries (1 failed)"](docs/screenshots/15-admin-failed-count.png)

Open it. The failed row says why, and has a **Send again** button.

![Webhook deliveries with one Failed row and its reason, "konnek did not accept the key or signing secret. Create new keys in konnek and paste them here.", and a Send again button](docs/screenshots/16-deliveries-failed.png)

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

![Webhook deliveries right after Send again: the message reads Waiting, and the list says "Sending again. Reload the list to see the result."](docs/screenshots/17-deliveries-sending-again.png)

Reload the list. When konnek takes the message, it reads **Sent**.

![Webhook deliveries after the reload: all three messages read Sent](docs/screenshots/18-deliveries-sent-again.png)

SuiteCRM sends the oldest first, to the subscription's *current* address with its *current* key and signing
secret, so keys you pasted in the meantime are used. It is the same message with the same `Konnek-Delivery-Id`, so a
message konnek had already accepted is not accepted a second time. Failed messages of a subscription you deleted
cannot be sent again.

### 8. Settings

**Admin › konnek › Webhook settings** has two settings, and below them the add-on's version with a **Check for
updates** button ([Update to a newer version](#9-update-to-a-newer-version)):

- **Wait for konnek at most (seconds)**: 10 unless you change it, from 1 to 60. If konnek takes longer, the
  message is marked Failed; you can send it again.
- **Keep failed deliveries for (days)**: 90 unless you change it, from 1 to 3650. Failed messages older than this
  are deleted and can no longer be sent again. Sent messages are kept 30 days.

A value out of range is not saved; SuiteCRM says *"Enter a whole number from 1 to 60."* (or the range of the
setting you got wrong), and neither value is saved until both are right.

![Webhook settings: wait for konnek at most 10 seconds, keep failed deliveries for 90 days, a Save button, and under Updates the installed version with a Check for updates button](docs/screenshots/19-settings.png)

### 9. Update to a newer version

Update with the button in Webhook settings, or install the newer zip over the installed one yourself. **Do not
uninstall first.**

| Way | What happens to your data | When |
|---|---|---|
| **Update** button in Webhook settings | Kept, as with the zip below | Your server can reach github.com |
| Install the newer zip over the old one | Kept: subscriptions, keys and the delivery list stay, and the subscriptions keep sending | Always works |
| Uninstall, then install | **Deleted, and nothing can bring it back** ([see below](#11-remove-the-add-on)) | Never to update; only to remove the add-on |

**With the button.** Open **Admin › konnek › Webhook settings**. Under **Updates** it shows the installed version.
Click **Check for updates**: SuiteCRM asks GitHub for the latest release (only when you click) and says *"Version
X.Y.Z is available."* with a link to what is new, or *"You have the latest version."* Click **Update to X.Y.Z**.
SuiteCRM downloads the release's zip, checks it against the SHA-256 checksum published with the release, and installs
it as the Module Loader would. The page then says *"Updated to X.Y.Z."* If the first number of the version changes
(a major update, say 1.4.0 to 2.0.0), SuiteCRM asks first, because such an update may change how the add-on works:
read what is new before you confirm. When the download fails or the zip does not match its checksum, nothing is
installed and the page says so. Your web server must be allowed to write SuiteCRM's files, as for the Module Loader.
After an update by the button, the Module Loader lists only the new version (no history line for the old one).

**With the zip.**

1. Download **suitecrm-webhooks-X.Y.Z.zip** from the [latest release](https://github.com/konnekde/suitecrm-webhook-addon/releases/latest).
2. In **Admin › Module Loader** choose the file, click **Upload**, then **Install**, then **Commit**, as in
   [Install the add-on](#1-install-the-add-on).

   ![The Module Loader after the upload of a newer zip: konnek webhooks 0.0.0 is installed, and the uploaded 0.0.1 is listed below with an Install button](docs/screenshots/20-module-loader-update-upload.png)

   ![The Ready To Install screen of the update, with the Commit and Cancel buttons](docs/screenshots/21-module-loader-update-ready.png)

Afterwards the list of installed extensions shows the new version with **Uninstall** still offered. The old version
stays in the list as history, without buttons.

![The Module Loader's list of installed extensions after the update: konnek webhooks 0.0.1 with Uninstall and Disable, and 0.0.0 below it without buttons](docs/screenshots/22-module-loader-updated.png)

SuiteCRM does not call this an update: the page says "Ready To Install", as for a first install. It treats the zip as
an update when its version is higher than the installed one. A zip with the same or a lower version is not taken as
an update.

**Keep the file name as you downloaded it.** SuiteCRM deletes the file of the package an update replaces, by its file
name. If the newer zip has the same file name as the installed one, SuiteCRM deletes the new file. Your data
survives, but **konnek webhooks** can then no longer be uninstalled in the Module Loader. Releases after 1.0.0 carry
the version in the file name, so they differ from each other. Version 1.0.0 was published as
`suitecrm-webhooks.zip`: updating from it to a newer zip is safe, because the names differ. Do not rename a zip
back to `suitecrm-webhooks.zip`.

Want a copy of your subscriptions before you update? See [Back up and move your subscriptions](#10-back-up-and-move-your-subscriptions).

### 10. Back up and move your subscriptions

**Export** writes every subscription to one file. **Import** reads such a file and creates the subscriptions in the
SuiteCRM you run it on. Use them:

- **before you uninstall** the add-on, because uninstalling deletes the subscriptions ([see below](#11-remove-the-add-on));
- **to move to a new SuiteCRM**: export on the old one, install the add-on on the new one, import there;
- **as a backup before an update**.

**The file holds your keys and signing secrets in plain text.** Export makes the file readable by its owner only and
says so. Keep it like a password, do not mail it or put it in a ticket, and delete it when you are done.

#### With the script from the release (any installed version, 1.0.0 too)

Download **konnek-webhooks-settings.sh** from the [latest release](https://github.com/konnekde/suitecrm-webhook-addon/releases/latest).
It works with every version of the add-on, including 1.0.0, which has no export of its own, because it brings the
export and import with it. For one run it puts them into a folder with a random name in SuiteCRM, runs them as the
user that owns SuiteCRM's files, and deletes the folder again, also when something fails. The file you export to or
import from stays where you put it; it never goes into SuiteCRM. The add-on has to be installed in the SuiteCRM you
export from or import into.

```
bash konnek-webhooks-settings.sh export subscriptions.json --suitecrm-root <SuiteCRM>
bash konnek-webhooks-settings.sh import subscriptions.json --suitecrm-root <SuiteCRM>
```

`<SuiteCRM>` is the folder SuiteCRM is in; without `--suitecrm-root` it is the folder you are in. In SuiteCRM 8 that
is the folder that holds `public/` and `bin/`, in SuiteCRM 7.15 the one that holds `config.php`.
Run it as `root` or as the user that owns SuiteCRM's files. SuiteCRM in a Docker container? Run the script on the
machine that has Docker and name the container; the file stays on that machine:

```
bash konnek-webhooks-settings.sh export subscriptions.json --container <container>
bash konnek-webhooks-settings.sh import subscriptions.json --container <container>
```

(In a container the folder is `/var/www/html` unless you give `--suitecrm-root`.)

Moving two subscriptions from the old SuiteCRM to the new one, each in a container called `suitecrm`. On the old
server you export; the script says again that the file holds secrets. The picture then shows the file with the key and
signing secret values hidden; in your file they are readable.

![A terminal: the export command prints the warning that the file holds live keys and signing secrets, and subscriptions.json lists two subscriptions with their key and signing secret hidden in the picture](docs/screenshots/23-export-script.png)

On the new server, with the add-on installed, you import. Running the same import again creates nothing, because both
subscriptions are there.

![A terminal: the import command prints "created 2, skipped 0"; the same command again prints "created 0, skipped 2"](docs/screenshots/24-import-script.png)

![The Webhook subscriptions list of the new SuiteCRM after the import: New leads and New contacts](docs/screenshots/25-imported-subscriptions.png)

#### With the scripts in the add-on (versions after 1.0.0)

The same two scripts are installed with the add-on. Run them on the SuiteCRM server as the web server user (often
`www-data`). In SuiteCRM 8:

```
sudo -u www-data php <SuiteCRM>/public/legacy/custom/include/konnek_webhooks/export_subscriptions.php /tmp/subscriptions.json
sudo -u www-data php <SuiteCRM>/public/legacy/custom/include/konnek_webhooks/import_subscriptions.php /tmp/subscriptions.json
```

In SuiteCRM 7.15, where there is no `public/legacy`:

```
sudo -u www-data php <SuiteCRM>/custom/include/konnek_webhooks/export_subscriptions.php /tmp/subscriptions.json
sudo -u www-data php <SuiteCRM>/custom/include/konnek_webhooks/import_subscriptions.php /tmp/subscriptions.json
```

The file belongs to the web server user, so read or copy it with `sudo`. Without a file name, export prints to the
screen; `import_subscriptions.php -` reads the file from the standard input.

#### What happens on import

- Each subscription is created through SuiteCRM, so its key and signing secret are encrypted with the key of the
  SuiteCRM you import into, and the subscription starts sending at once (if it is active).
- A subscription that has the **same name, module and address** as one that is already there is skipped, so you can
  run the import twice without making duplicates. A skipped subscription is not changed.
- The delivery list is not part of the file.
- A file this add-on did not write, or with a subscription that is not complete, is refused and nothing is created.
  The last line tells you how many subscriptions were created and how many skipped.

### 11. Remove the add-on

1. Open **Admin › Module Loader**, find **konnek webhooks** in the list of installed extensions and click **Uninstall**.
2. SuiteCRM says "Ready To Uninstall". Click **Commit**.

![The Ready To Uninstall screen with the Commit and Cancel buttons](docs/screenshots/26-module-loader-uninstall.png)

SuiteCRM then sends no more messages. **Uninstalling deletes the add-on's data without asking**: the add-on's
tables are removed, so every subscription (with its key and signing secret) and the whole delivery list are gone.
Disconnect the source in konnek as well, so that its key stops working. To keep your subscriptions, export them
first ([Back up and move your subscriptions](#10-back-up-and-move-your-subscriptions)).

## Build it yourself

`bash build-suitecrm-webhooks.sh` writes `target/suitecrm-webhooks-<version>.zip`, named after the version in `manifest.php`.
`bash build-suitecrm-webhooks_selftest.sh` checks the build script.

## Contributing

The engineering rules (modules, code style, testing, security, build and release) are in
[AGENTS.md](AGENTS.md) and `docs/dev/`. Each rule says which check enforces it.

`bash check.sh` runs every check in about 20 seconds: Composer validation and audit, a PHP 8.2 lint,
PHP-CS-Fixer (PER coding style), PHPStan (highest level, strict rules), PHPMD and cognitive complexity,
deptrac (module boundaries), shellcheck, the secret scan and the script selftests. Only Docker is needed.

## Tests

`bash run-integration-tests.sh` installs the add-on through the Module Loader of a real SuiteCRM 8, with
a MockServer standing in for konnek; `bash run-integration-tests.sh --suitecrm-7` does the same in a real
SuiteCRM 7.15. It then checks every message the add-on sends (or must not send): the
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

`bash make-screenshots.sh --suitecrm-7` takes the pictures of [docs/INSTALL_SUITECRM_7.md](docs/INSTALL_SUITECRM_7.md),
in a real SuiteCRM 7.15. The rest of this section is about the pictures on this page.

`bash make-screenshots.sh` takes the pictures of [How to use it](#how-to-use-it) again: a real browser (Playwright's
Chromium, in Docker) walks through the add-on in a real SuiteCRM 8, with the same MockServer standing in for konnek,
and writes the PNG files to `docs/screenshots/`. It installs the add-on in the Module Loader, so those pictures are
real too. So are the terminals: the test runs `konnek-webhooks-settings.sh` against two SuiteCRMs, and the browser
draws what it printed (container ids and folders are replaced by `suitecrm` and the file name; the key and signing
secret values in the picture of the exported file are hidden). Only Docker is needed. It is not part of the default test run. Commit the new pictures when the add-on's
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
`vX.Y.Z` and a [GitHub release](https://github.com/konnekde/suitecrm-webhook-addon/releases) with the zip `suitecrm-webhooks-X.Y.Z.zip` and
generated release notes. The first release is `1.0.0`. In the repository `manifest.php` keeps the
placeholder version `0.0.0`, so a zip you build yourself says `0.0.0`.
`bash release-bump_selftest.sh` and `bash release-version_selftest.sh` check the version logic.

## License

Apache License 2.0, see [LICENSE](LICENSE).
