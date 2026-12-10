#!/bin/bash
# The quality gate: every static check the engineering rules ask for, in one command, locally and in CI.
# Usage: check.sh
# Only Docker is needed on the machine. The PHP tools run in the integration tests' runner image (composer, PHP 8.5),
# the PHP floor lint in a PHP 8.2 image, shellcheck in its official image. Nothing is installed on the host.
# What runs, and the rule each step keeps (the configs say why in their own header comment):
#   composer validate --strict, composer audit   the manifest is valid; no installed package has a known advisory
#   PHP 8.2 lint                                 the add-on parses on the oldest PHP SuiteCRM 8.10 supports
#   php-cs-fixer (two configs)                   layout (PER-CS, PHP 8.2 migration) and declare(strict_types=1)
#   phpstan                                      types, bugs and cognitive complexity, level max, add-on and tests
#   phpmd                                        cyclomatic/NPath/length/parameter limits, unused code, no else
#   deptrac                                      who may name whom: core, beans, controllers, views, tests
#   no suppressions                              no ignore comment, baseline file or ignore list in any config
#   the scripts: shellcheck, the secrets scan, every *_selftest.sh
# Every step runs even when an earlier one failed, so one run lists everything to fix. Exit 0 when all pass.
# The SuiteCRM sources PHPStan reads (a public release zip, not committed) are fetched once into target/suitecrm-legacy.
# Not here on purpose: mutation testing (Infection) - the add-on runs only inside a SuiteCRM container, so no unit
# suite exists whose coverage could be measured; the integration tests are the safety net, run by run-integration-tests.sh.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
cd "$SCRIPT_DIR"

SUITECRM_VERSION="$(sed -n 's/^SUITECRM_VERSION=//p' run-integration-tests.sh)"
RUNNER_IMAGE=konnek-webhook-addon-runner
FLOOR_IMAGE=php:8.2-cli
SHELLCHECK_IMAGE=koalaman/shellcheck:v0.12.0
LEGACY_DIR=target/suitecrm-legacy

START=$SECONDS

# The host user, so that vendor/ and target/ are not root's; no Docker socket, nothing here starts a container.
run_in_runner() {
    docker run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -e HOME=/tmp \
        -v "$SCRIPT_DIR":/app -w /app "$RUNNER_IMAGE" "$@"
}

# The SuiteCRM legacy sources (include/, data/, modules/, ModuleInstall/) that the add-on's classes extend and call.
fetch_suitecrm_sources() {
    if [ "$(cat "$LEGACY_DIR/.version" 2>/dev/null || true)" = "$SUITECRM_VERSION" ]; then
        return
    fi
    echo "fetching the SuiteCRM $SUITECRM_VERSION legacy sources"
    rm -rf "$LEGACY_DIR" target/suitecrm-download
    mkdir -p target/suitecrm-download
    run_in_runner sh -c "
        set -e
        curl -fsSL 'https://github.com/SuiteCRM/SuiteCRM-Core/releases/download/v$SUITECRM_VERSION/SuiteCRM-$SUITECRM_VERSION.zip' \
            -o target/suitecrm-download/suitecrm.zip
        unzip -q target/suitecrm-download/suitecrm.zip \
            'public/legacy/include/*.php' 'public/legacy/data/*.php' 'public/legacy/modules/*.php' \
            'public/legacy/ModuleInstall/*.php' -d target/suitecrm-download/unpacked
        mkdir -p $LEGACY_DIR
        mv target/suitecrm-download/unpacked/public/legacy/* $LEGACY_DIR/
        echo '$SUITECRM_VERSION' > $LEGACY_DIR/.version
    "
    rm -rf target/suitecrm-download
}

docker build -q -t "$RUNNER_IMAGE" tests/docker/runner >/dev/null
run_in_runner composer install --no-interaction --no-progress --quiet
fetch_suitecrm_sources
# PHPStan resolves require_once 'custom/include/konnek_webhooks/X.php' through this include path (phpstan/bootstrap.php).
mkdir -p target/suitecrm-root/custom/include
ln -sfn ../../../../suitecrm-webhooks/include target/suitecrm-root/custom/include/konnek_webhooks

SUMMARY=()
FAILED=0
# run_step <name> <command...>: output as it comes, the result and the seconds in the summary, the run goes on.
run_step() {
    local name="$1" started=$SECONDS status=0
    shift
    echo
    echo "==> $name"
    "$@" || status=$?
    local took=$((SECONDS - started))
    if [ "$status" -eq 0 ]; then
        SUMMARY+=("$(printf 'pass  %4ss  %s' "$took" "$name")")
    else
        SUMMARY+=("$(printf 'FAIL  %4ss  %s' "$took" "$name")")
        FAILED=1
    fi
}

floor_lint() {
    docker run --rm --user "$(id -u):$(id -g)" -v "$SCRIPT_DIR":/app:ro -w /app "$FLOOR_IMAGE" sh -c '
        count=0
        for file in $(find suitecrm-webhooks -name "*.php" | sort); do
            out=$(php -l "$file") || { echo "$out"; exit 1; }
            count=$((count + 1))
        done
        echo "$count files parse on PHP $(php -r "echo PHP_VERSION;")"
    '
}

# A rule broken is fixed in the code. An ignore comment, a baseline or an ignore list would hide it instead.
no_suppressions() {
    local found=0
    if grep -rnE '@phpstan-ignore|phpstan-ignore|SuppressWarnings|phpcs:|@codeCoverageIgnore|@psalm-|php-cs-fixer:|@formatter:off|@infection' \
        suitecrm-webhooks tests; then
        found=1
    fi
    if grep -nE 'ignoreErrors|baseline|skip_violations' phpstan.neon deptrac.yaml phpmd.xml .php-cs-fixer*.php; then
        found=1
    fi
    if find . \( -path ./vendor -o -path ./target -o -path ./.git \) -prune -o \
        \( -name '*baseline*' -o -name '.phpmd*' \) -print | grep .; then
        found=1
    fi
    if grep -rn 'shellcheck disabl[e]' --include='*.sh' --exclude-dir=vendor --exclude-dir=target --exclude-dir=.git . .githooks; then
        found=1
    fi
    [ "$found" -eq 0 ] && echo "no suppression comment, baseline or ignore list"
    return "$found"
}

shellcheck_scripts() {
    local files=()
    while IFS= read -r file; do
        files+=("$file")
    done < <(find . \( -path ./vendor -o -path ./target -o -path ./.git -o -path ./.idea \) -prune -o -name '*.sh' -print | sort)
    files+=(.githooks/pre-commit)
    docker run --rm -v "$SCRIPT_DIR":/mnt -w /mnt "$SHELLCHECK_IMAGE" "${files[@]}" || return 1
    echo "${#files[@]} scripts clean"
}

selftests() {
    local test status=0
    for test in ./*_selftest.sh; do
        bash "$test" || status=1
    done
    return "$status"
}

run_step "composer validate --strict" run_in_runner composer validate --strict
run_step "composer audit" run_in_runner composer audit --locked
run_step "PHP 8.2 floor lint" floor_lint
run_step "php-cs-fixer: layout" run_in_runner vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php
run_step "php-cs-fixer: strict_types" run_in_runner vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.strict-types.php
run_step "phpstan" run_in_runner vendor/bin/phpstan analyse --memory-limit=2G --no-progress
run_step "phpmd" run_in_runner vendor/bin/phpmd analyze suitecrm-webhooks --format text --ruleset phpmd.xml --suffixes php --no-progress
run_step "deptrac" run_in_runner vendor/bin/deptrac analyse --config-file=deptrac.yaml --fail-on-uncovered --no-progress \
    --cache-file=target/.deptrac.cache
run_step "no suppressions" no_suppressions
run_step "shellcheck" shellcheck_scripts
run_step "scan-secrets" bash scan-secrets.sh
run_step "script selftests" selftests

echo
echo "==> summary"
printf '%s\n' "${SUMMARY[@]}"
echo "total $((SECONDS - START))s"
if [ "$FAILED" -ne 0 ]; then
    echo "check failed" >&2
    exit 1
fi
echo "check passed"
