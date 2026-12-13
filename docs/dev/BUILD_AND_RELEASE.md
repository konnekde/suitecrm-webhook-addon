# Build and release

How to run the checks, what CI runs, how commits turn into releases, and how the secret hook works. For people and coding agents who change code, scripts or the pipeline.

Only Docker is needed on the machine. The PHP tools run in a container (`tests/docker/runner`, built on `composer:2`), so nothing is installed on the host.

## The commands

| Command | Time | What it does |
|---|---|---|
| `bash check.sh` | about 20 s warm | Every static check, below |
| `bash run-integration-tests.sh` | about 1.5 min | Builds the zip, starts SuiteCRM 8.10.2 with MariaDB and MockServer, runs `tests/Integration`. Pass PHPUnit arguments to run one test: `bash run-integration-tests.sh --filter ResendTest` |
| `bash run-integration-tests.sh --suitecrm-7` | about as long | The same in SuiteCRM 7.15.2, without the group `suitecrm-8` ([TESTING.md](TESTING.md#suitecrm-8-and-suitecrm-715)). The option comes before the PHPUnit arguments |

**Run them all before you push.** The full gate is cheap here, so it runs locally and again in CI.

The first `check.sh` run builds the runner image, installs the Composer packages and downloads the SuiteCRM legacy sources into `target/suitecrm-legacy`. It reuses them while the version in `run-integration-tests.sh` (`SUITECRM_VERSION`) is unchanged. `check.sh` runs every step even when an earlier one fails, prints a summary with the seconds per step, and exits 0 only when all steps pass. To read a failure again, save the output to a file (`bash check.sh 2>&1 | tee target/check.log`) instead of running the step a second time.

Both scripts write to `target/` and `vendor/` (both git-ignored). Run one at a time per checkout.

## What `check.sh` runs

| Step (as named in the summary) | Tool and config | What it keeps true |
|---|---|---|
| composer validate --strict | `composer.json`, `composer.lock` | The manifest is valid and the lock file is current |
| composer audit | `composer audit --locked` | No installed package has a known advisory |
| PHP 8.2 floor lint | `php -l` in `php:8.2-cli` over every `.php` under `suitecrm-webhooks/` | The add-on parses on the oldest PHP SuiteCRM 8.10 supports |
| php-cs-fixer: layout | `.php-cs-fixer.dist.php` | Layout (PER-CS, PHP 8.2 migration) |
| php-cs-fixer: strict_types | `.php-cs-fixer.strict-types.php` | `declare(strict_types=1)` where it is safe |
| phpstan | `phpstan.neon` | Types, bugs, deprecations, cognitive complexity |
| phpmd | `phpmd.xml`, over `suitecrm-webhooks/` | Cyclomatic and NPath limits, length, unused code, no `else` |
| deptrac | `deptrac.yaml`, `--fail-on-uncovered` | Who may name whom ([MODULES.md](MODULES.md)) |
| no suppressions | `grep` in `check.sh` | No ignore comment, baseline or ignore list ([CODE_STYLE.md](CODE_STYLE.md#no-suppressions)) |
| shellcheck | `koalaman/shellcheck:v0.12.0` over every `*.sh` and `.githooks/pre-commit` | The scripts are clean |
| scan-secrets | `scan-secrets.sh`, `.gitleaks.toml` | No secret in the tree or the history |
| script selftests | every `./*_selftest.sh` | The scripts do what their header says |

PHPStan reads the SuiteCRM sources as input only (`scanDirectories: target/suitecrm-legacy`, `bootstrapFiles: phpstan/bootstrap.php`, `stubFiles: phpstan/suitecrm.stub`). They are a public release zip, never committed.

To add a check: put the tool in `require-dev`, put its config in the repository root, add one `run_step` line to `check.sh`, and fix everything it reports in the same change. A baseline is not allowed. A new script also gets a `_selftest.sh`.

## CI

`.github/workflows/build.yml` runs on every push to `main` and on every pull request.

| Job | Runs | Needs |
|---|---|---|
| `build` | The build, release-version, release-bump and settings-script selftests; `bash build-suitecrm-webhooks.sh` and `bash build-settings-script.sh`; uploads the zip and the settings script as an artifact | none |
| `secrets` | `scan-secrets_selftest.sh` and `scan-secrets.sh` over the full history (`fetch-depth: 0`) | none |
| `check` | `bash check.sh`, with `target/suitecrm-legacy` cached by the hash of `run-integration-tests.sh` | none |
| `integration` | `bash run-integration-tests.sh`, and beside it `bash run-integration-tests.sh --suitecrm-7` | none |
| `release` | Decides the version, stamps it into the checkout, builds, tags and publishes through the API; commits nothing. Only on a push to `main`. | `build`, `check`, `secrets`, `integration` |

A CI failure is reproduced with the same script. Push, then check the run and fix what it reports.

## PHP versions

| What | Value | Enforced by |
|---|---|---|
| Floor of the shipped code | PHP 8.2. SuiteCRM 8.10 supports 8.2 to 8.4 ([compatibility matrix](https://docs.suitecrm.com/8.x/admin/compatibility-matrix/)). | `composer.json`: `"php": ">=8.2"`; `check.sh` "PHP 8.2 floor lint"; `phpstan.neon`: `phpVersion: min: 80200`; `.php-cs-fixer.dist.php`: `@PHP8x2Migration` |
| Highest version analysed | PHP 8.4 | `phpstan.neon`: `phpVersion: max: 80499` |
| Dev tools and tests | Newer than the floor | `composer.json`: `config.platform.php` is `8.3.0`; the test SuiteCRM image is `php:8.3-apache` |

The lint proves syntax on 8.2 only. The integration suite runs on PHP 8.3 only, for SuiteCRM 8 and 7.15 alike. SuiteCRM 7.15 itself also runs on PHP 8.1; the add-on does not. A library function newer than 8.2 is review only.

Raise the floor when SuiteCRM drops 8.2. Change `composer.json`, the lint image in `check.sh`, `phpstan.neon` and the fixer's migration set in one commit.

## Secret scan and the pre-commit hook

This repository is public. `scan-secrets.sh` runs gitleaks over the git history and the working tree. It uses a local `gitleaks` or the pinned image `ghcr.io/gitleaks/gitleaks:v8.30.1`. It fails when neither is available: a scan that silently passes is worse than none. `.gitleaks.toml` extends gitleaks' default rules and skips `vendor/` and `target/`.

Switch the hook on once per clone, with a symlink:

```bash
ln -sf ../../.githooks/pre-commit .git/hooks/pre-commit
```

The hook runs `scan-secrets.sh --staged` and stops a commit that stages a secret. It uses a symlink and not `core.hooksPath`, because `core.hooksPath` would bypass a global hook dispatcher. `git commit --no-verify` skips it, so CI's `secrets` job is the backstop. Enforced by: `scan-secrets_selftest.sh` (a planted fake token fails the scan; the hook refuses a commit that stages one).

## Commits and releases

Releases are automatic. Every merge to `main` that passes `build`, `check`, `secrets` and `integration` runs the `release` job.

Write each commit message in [Conventional Commits](https://www.conventionalcommits.org) form: `type(scope): subject`. The scope is optional. `release-bump.sh` reads the messages since the last `vX.Y.Z` tag and prints one word:

| Commits since the last release | Next version |
|---|---|
| `type!:` in a subject, or a `BREAKING CHANGE:` footer | major |
| `feat:` | minor |
| `fix:` | patch |
| only `docs:`, `chore:`, `test:`, `ci:`, `refactor:` and the like | no release |

Then `release-version.sh <bump>` writes the new version and today's UTC date into the `'version'` and `'published_date'` lines of `suitecrm-webhooks/manifest.php`, and nothing else. It does so in the job's own checkout only: `main` takes changes only through pull requests, so the job commits nothing. It builds the zip from that checkout and creates the tag `vX.Y.Z` and a GitHub release with the zip `suitecrm-webhooks-X.Y.Z.zip`, its checksum `suitecrm-webhooks-X.Y.Z.zip.sha256` (which the add-on's Update button checks the download against), the script `konnek-webhooks-settings.sh` and generated notes through the API (`gh release create --target <commit>`). The first release is `1.0.0`. In the repository both lines keep their placeholder (`0.0.0`); never edit them by hand.

| Rule | Enforced by |
|---|---|
| Version bump and file edit follow the table above. | `release-bump_selftest.sh`, `release-version_selftest.sh` (run by `build` and by `check.sh`) |
| A commit message is in Conventional Commits form. | review only: there is no commit-message hook. A message in another form causes no release and no error. |
| One concern per commit and per branch. `feat:` for code that adds behavior, `fix:` for a repair, `docs:` or `chore:` for the rest. | review only |
| A breaking change is marked `!` or with a `BREAKING CHANGE:` footer, and the maintainer confirms it first. | review only |
| The release commit does not start a new CI run (it is pushed with the workflow's own token). | `build.yml` comment on the `release` job |
| The zip has `manifest.php` at its root, and the build refuses a folder without one. | `build-suitecrm-webhooks_selftest.sh` |
| The zip carries this repository's `LICENSE` at its root. It is not named `LICENSE.txt`: the Module Loader would then ask the administrator to accept it before every install. | `build-suitecrm-webhooks_selftest.sh` (the file); review only (the name's reason) |
| The build writes the zip's SHA-256 beside it as `sha256sum` prints it (`<zip>.sha256`), and the release publishes both. | `build-suitecrm-webhooks_selftest.sh`; the release job in `.github/workflows/build.yml` (review only) |
| The zip's file name carries the manifest's version (`suitecrm-webhooks-1.0.1.zip`; a build from the repository gives `suitecrm-webhooks-0.0.0.zip`), and the build refuses a manifest without a `'version'` line. SuiteCRM deletes the previous package file by name when a newer version is installed over it: with one fixed name it would delete the new file, and the add-on could no longer be uninstalled. | `build-suitecrm-webhooks_selftest.sh`; `tests/Integration/UpgradeTest.php` |
| The release carries `konnek-webhooks-settings.sh`: `konnek-webhooks-settings.sh` with the add-on's export and import PHP appended after a `__PAYLOAD__` line. The PHP is read from `suitecrm-webhooks/include/` at build time and never copied by hand. | `build-settings-script_selftest.sh`; `tests/Integration/SettingsScriptTest.php` runs the built script; `build.yml` jobs `build` and `release` |
