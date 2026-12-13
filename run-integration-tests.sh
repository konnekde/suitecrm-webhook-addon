#!/bin/bash
# Runs the integration tests: the add-on in a real SuiteCRM (own MariaDB, a MockServer standing in for konnek).
# Usage: run-integration-tests.sh [--suitecrm-7] [phpunit arguments]
#   --suitecrm-7   the same tests in SuiteCRM 7.15 instead of 8, without those of what only SuiteCRM 8 has (the group
#                  suitecrm-8: its GraphQL API, and release 1.0.0 of the add-on, which installs in SuiteCRM 8 only)
# Only Docker is needed on the machine. Composer and PHPUnit run in a container of their own, with the Docker socket,
# because the tests start the SuiteCRM, MariaDB and MockServer containers themselves (testcontainers-php).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
cd "$SCRIPT_DIR"

# check.sh reads the first one: PHPStan analyses against that SuiteCRM.
SUITECRM_VERSION=8.10.2
SUITECRM_7_VERSION=7.15.2

PHPUNIT_OPTIONS=()
if [ "${1:-}" = --suitecrm-7 ]; then
    shift
    SUITECRM_VERSION="$SUITECRM_7_VERSION"
    PHPUNIT_OPTIONS=(--exclude-group suitecrm-8)
fi
SUITECRM_MAJOR="${SUITECRM_VERSION%%.*}"
SUITECRM_IMAGE="konnek-suitecrm-test:$SUITECRM_VERSION"
RUNNER_IMAGE=konnek-webhook-addon-runner

# The add-on exactly as an administrator gets it: the zip the build script makes, which the tests install.
ADDON_ZIP="$(bash build-suitecrm-webhooks.sh)"
ADDON_ZIP="${ADDON_ZIP#"$SCRIPT_DIR"/}"
# The script administrators download from a release, with the add-on's PHP at its end.
SETTINGS_SCRIPT="$(bash build-settings-script.sh)"
SETTINGS_SCRIPT="${SETTINGS_SCRIPT#"$SCRIPT_DIR"/}"

docker build -q --target "suitecrm-$SUITECRM_MAJOR" --build-arg SUITECRM_VERSION="$SUITECRM_VERSION" -t "$SUITECRM_IMAGE" tests/docker/suitecrm >/dev/null
docker build -q -t "$RUNNER_IMAGE" tests/docker/runner >/dev/null

# --network host: the tests reach the containers they start on the ports Docker published for them.
# The host user, so that vendor/ is not root's; the socket's group, so that user may use Docker.
run_in_runner() {
    docker run --rm --network host \
        --user "$(id -u):$(id -g)" --group-add "$(stat -c %g /var/run/docker.sock)" \
        -e COMPOSER_HOME=/tmp/composer -e SUITECRM_TEST_IMAGE="$SUITECRM_IMAGE" -e SUITECRM_MAJOR="$SUITECRM_MAJOR" \
        -e ADDON_ZIP="$ADDON_ZIP" -e SETTINGS_SCRIPT="$SETTINGS_SCRIPT" \
        -v /var/run/docker.sock:/var/run/docker.sock -v "$SCRIPT_DIR":/app -w /app \
        "$RUNNER_IMAGE" "$@"
}

run_in_runner composer install --no-interaction --no-progress
run_in_runner vendor/bin/phpunit "${PHPUNIT_OPTIONS[@]}" "$@"
