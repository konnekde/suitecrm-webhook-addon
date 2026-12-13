# Testing

How tests are written and run here, and what is not tested yet. For people and coding agents who change behavior. Each rule names what enforces it, or says "review only" and why.

## What exists

| Suite | Where | What it proves | Run with |
|---|---|---|---|
| Integration | `tests/Integration/` | The add-on, installed from the built zip through the Module Loader of a real SuiteCRM 8.10, sends what it must (and nothing else) to a MockServer standing in for konnek | `bash run-integration-tests.sh` (about 1.5 minutes) |
| Integration, SuiteCRM 7.15 | the same tests | The same, in a real SuiteCRM 7.15 | `bash run-integration-tests.sh --suitecrm-7` |
| Screenshots | `tests/Screenshots/`, `tests/browser/` | The pictures in the README and in `docs/INSTALL_SUITECRM_7.md` match the screens | `bash make-screenshots.sh`, `bash make-screenshots.sh --suitecrm-7` |
| Script selftests | `*_selftest.sh` | The shell scripts do what their header says | `bash check.sh`, step "script selftests" |

There is no unit suite. The integration suite is the safety net for every change today.

Only Docker is needed on the machine. PHPUnit and testcontainers-php run in a container of their own (`tests/docker/runner/Dockerfile`).

## The development loop

| Rule | Enforced by |
|---|---|
| **Test first, one use case per cycle.** Write the test for the next use case. Watch it fail for the expected reason. Write the least code that makes it pass. Then remove what the test does not need. Repeat. | review only: no gate can see the order of work |
| **Every change comes with tests.** A bug fix starts from a test that reproduces it. A refactor needs the suite green before and after. | review only: process |
| **A green test and its code land together.** Leave a red test behind only when the maintainer asked for the test alone. | review only: process |
| **A failing test is fixed in production code.** Changing a test, its assertions or its fixtures changes what it pins down, and that is the maintainer's call. Adding a row to an existing data provider is not a change of intent. | review only: process |
| **A timeout is never fixed by raising it.** Find the real cause: wrong data, missing setup, a changed screen. | review only |
| **Read a failure in the log, do not re-run.** Write the run's output to a file and read that. | review only |

## Integration tests

| Rule | Enforced by |
|---|---|
| Tests drive SuiteCRM from outside (its web pages, the container's shell, its database through `SuiteCrm::sql()`) and name no add-on class. A test that needs a user's view of SuiteCRM makes the user with `SuiteCrm::createUser()` (no administrator, no role; gone after the test) and drives the pages and GraphQL as that user through `signedInAs()` (`Session`); `administrator()` is the same for the administrator. | `deptrac.yaml`: `Tests: [TestTooling]` |
| One stack per run: `Stack::get()` starts SuiteCRM, MariaDB and MockServer once and installs the add-on through the Module Loader. No other test starts or drives SuiteCRM, except a test that changes which version is installed: `UpgradeTest` and `UpdateTest` start a stack of their own with `Stack::ownWithoutAddOn()`, and so do `SubscriptionBackupTest` (a second SuiteCRM with a key of its own) and `SettingsScriptTest` (one with the v1.0.0 release, downloaded into `target/` and checked against its SHA-256). | review only |
| Every test starts clean. `WebhookTestCase::setUp` resets MockServer and `tearDown` calls `removeWhatTheTestMade()`. | `WebhookTestCase` (every test extends it); review only for a test that does not |
| konnek is a MockServer, and so is GitHub: `SuiteCrm::takeReleasesFrom()` stores a `releases_url` row in the add-on's config category, and `MockServer::servesRelease()` answers as GitHub's latest release. No test calls a real external address. A host that must not resolve uses a `.invalid` name (`http://konnek.invalid/x` in `DeliveryOutcomeTest`). | review only |
| A container waits for a log line, never for a port. `Stack` uses `WaitForLog('started on port: 1080')` and `WaitForLog('resuming normal operations')`. | review only |
| Wait for an outcome, not for time. Use `awaitDelivery`, `awaitNoSendInTheBackground`. A fixed sleep is allowed only to cross a clock boundary SuiteCRM reads (`aSecondPasses()`). | review only |
| The test runner has `failOnWarning` and `failOnRisky`: a warning or a test with no assertion fails the run. | `phpunit.xml`: `failOnWarning="true" failOnRisky="true"` |

## SuiteCRM 8 and SuiteCRM 7.15

One suite runs in both. SuiteCRM 8 carries the code the add-on is installed into in `public/legacy`; in SuiteCRM 7.15 that code is the whole web root.

| Rule | Enforced by |
|---|---|
| A test names no `public/legacy` and no `/legacy/`. `tests/Integration/Support/Layout.php` knows the folder and the address of each version. | the `--suitecrm-7` run fails |
| A test of something only SuiteCRM 8 has is in `#[Group('suitecrm-8')]`, which the `--suitecrm-7` run leaves out: the GraphQL API, and release 1.0.0 of the add-on, whose manifest takes SuiteCRM 8 only. Nothing else belongs there: a test that fails in 7.15 shows a bug. | review only |
| A call to something SuiteCRM 7.15 does not have is guarded (`KonnekWebhooksFailedCountLabel::clearCacheOfSuiteCrm8`). PHPStan reads the SuiteCRM 8 sources only, so it does not see such a call. | the `--suitecrm-7` run |

The README's pictures show SuiteCRM 8; `docs/INSTALL_SUITECRM_7.md` has its own ([Screenshots](#screenshots)).

## Writing a test

Before you add a test, ask five questions:

1. Is the behavior already asserted somewhere? A happy path lives in one place (`LeadCreatedTest` holds the created message). Another test adds only what that one does not assert.
2. Is there a data provider it fits? Add a row, not a method.
3. Is the object wide? Compare it to a golden file.
4. Does it need a new helper? Only if the helper passes the admission rule below.
5. How many lines does it cost? Aim for the smallest test that still reads clearly. A fold that makes a test harder to read than the copies it replaced is a bad fold.

| Rule | Enforced by |
|---|---|
| **Rows, not methods.** Tests that differ only in data become rows of a `#[DataProvider]`. Each row has a string key that reads as a sentence (`'answers 401'`, `'the host name is unknown'`). | review only for the rule and the labels; `phpstan.neon` includes `phpstan-phpunit` (extension and rules) for PHPUnit usage in general |
| Rows carry inputs and expected outputs, nothing else. No boolean flag cell that skips a step. A row that needs a different arrange step is its own test. | review only |
| **Assert the exact value.** `self::assertSame($expected, $actual)`, on the whole value (`['status' => 'failed', 'reason_code' => 'refused', 'http_status' => '401']`). No "contains" or "one of these" when the path gives one answer. | review only |
| **A golden file for a wide object.** About five field assertions on one object is the point where a golden file is shorter and says more. Example: `tests/Integration/golden/lead_record_keys.json` holds the field names of a lead record. Write it by hand. A value that changes between runs is asserted in code, never put into the golden file. | review only |
| **A helper has two callers or more**, a name that says what it sets up (`subscribeTo`, `aSecondPasses`) and no hidden assertions. A helper whose last caller is gone is deleted. | PHPStan and PHPMD report an unused private method; a public helper is review only |
| One level of indirection from test to arrange at most. A helper that calls a helper that calls a helper is inlined. | review only |
| Test method names are full sentences (`testASlowKonnekDoesNotHoldUpTheSave`). | review only |

## Unit tests and mutation testing

Neither exists yet, and neither is enforced.

**Why no unit suite.** The add-on's code names SuiteCRM classes and globals (`DBManagerFactory`, `BeanFactory`, `$GLOBALS`) and is loaded with `require_once 'custom/include/konnek_webhooks/...'`. It runs only inside a booted SuiteCRM. The deptrac layer `Tests` also forbids a test to name an add-on class.

**Why no mutation testing.** Mutation testing needs a test suite that runs the code in the PHPUnit process, so that coverage and mutants can be measured. The integration tests run the add-on in the SuiteCRM container, not in that process. So there is nothing to mutate against: [Infection](https://infection.github.io/) is not installed, there is no `infection.json5`, and `check.sh` says so in its header.

**What would enable both.**

1. Split off code that names no SuiteCRM class (`KonnekWebhooksSigner`, `KonnekWebhooksReasons`, the field filter in `KonnekWebhooksPayload`) so a PHPUnit process can load it. The restructure in [MODULES.md](MODULES.md#target-layout-not-yet-applied) does this, and its open questions come first.
2. Add a `unit` test suite to `phpunit.xml` and allow it to name add-on classes in `deptrac.yaml` (a second layer for unit tests).
3. Put a coverage driver (`pcov` or Xdebug) into `tests/docker/runner/Dockerfile`.
4. Add Infection to `require-dev` with an `infection.json5` that mutates the pure-logic sources and excludes the SuiteCRM-facing shells. Set the minimum scores to the first measured value, then raise them. Never invent a number.
5. Add an on-demand `mutation.sh`. It is not part of `check.sh`.

**Rules for the unit suite, once it exists** (not enforced today):

| Rule | Planned enforcement |
|---|---|
| A unit test reaches a module through its public class and asserts outcomes: a returned value, state read back, what a fake now holds. It never asserts which method was called or how often. | review; PHPStan disallowed-calls on `createMock` and `getMockBuilder` in `tests/Unit` |
| No reflection into the subject (`ReflectionClass`, `setAccessible`). No method made `public` only for a test. | review |
| Never mock the add-on's own types. A port gets a hand-written `InMemory<Port>` fake. A fake answers in the order it was filled and never sorts. | review |
| A class that needs SuiteCRM (shells, `vardefs.php`, `metadata/`, `send_delivery.php`) has no unit test. Its behavior is asserted in the integration suite. Name that test before you skip a unit test. | review |

**Rules for running Infection, once it exists:**

- Do not change production code or tests to kill a mutant, or to raise the score, unless the maintainer asked. Reporting survivors is the default.
- A failure of the initial test run is not a mutation result. Mutation never started.
- Report outcomes per category (killed, survived, not covered), not only the percentage.
- Run one at a time per checkout.

## Screenshots

`bash make-screenshots.sh` walks a real browser through the add-on and writes `docs/screenshots/*.png`. It is not part of the default run: `phpunit.xml` lists only `tests/Integration`. The script fails when one of the 26 expected pictures is missing or empty. Commit the new pictures when a screen changes. Enforced by: `make-screenshots.sh` (the `EXPECTED` list and the size check).

The walk-through, in the order of the pictures (`ScreenshotsTest` runs `tests/browser/screenshots.mjs` three times, one `PHASE` each, so that it can run commands between the browser's runs):

| Pictures | Phase | What happens |
|---|---|---|
| 01-19 | `walk` | Install in the Module Loader, a subscription, the test message, records, a failed delivery sent again, the settings |
| 20-22 | `walk` | Update: a zip with a higher version (`AddOnZip::builtAs('0.0.1')`) goes over the installed one |
| 23-25 | `backup` | Between the runs, the test exports with the built `konnek-webhooks-settings.sh`, starts a second SuiteCRM with the add-on and imports twice. The browser draws what the script printed (23, 24; a terminal page, no SuiteCRM) and photographs the second SuiteCRM's subscription list (25) |
| 26 | `uninstall` | Removal, last because the export needs the add-on installed |

`bash make-screenshots.sh --suitecrm-7` writes `docs/screenshots/suitecrm-7/*.png` (7 pictures, its own `EXPECTED` list): the phase `suitecrm-7` of the same `screenshots.mjs`, which shares the install steps with `walk` and adds the way to Admin (00) and the empty subscription list (06).

The terminal text is real output: only the container id and the working folder are replaced by the names an administrator types (`suitecrm`, `subscriptions.json`), and the test fails if either is still in the text. The key and signing secret values of the exported file are hidden in picture 23, and the picture says so. Review only: look at every new picture for raw CSS, test ids and secret-looking values, and at its readability at the README's width; the secret scan does not read PNG files.

## Scripts

A shell script with logic has a `<name>_selftest.sh` beside it: `build-suitecrm-webhooks`, `release-bump`, `release-version`, `scan-secrets` have one. `check.sh` runs every `*_selftest.sh` it finds and runs shellcheck over every `*.sh`. A script without a selftest is review only.
