#!/bin/bash
# Makes the screenshots the README shows: a real browser (Playwright's official image, Chromium) walks through the
# add-on in a real SuiteCRM 8 - installs it in the Module Loader, subscribes, tests, changes records, fails, sends again,
# updates it, exports the subscriptions and imports them into a second SuiteCRM, removes it - with a MockServer standing
# in for konnek. The PNG files land in docs/screenshots/, numbered in story order.
# Usage: make-screenshots.sh [--suitecrm-7]
#   --suitecrm-7   the pictures of docs/INSTALL_SUITECRM_7.md instead: the installation in a real SuiteCRM 7.15, into
#                  docs/screenshots/suitecrm-7/
# Only Docker is needed, as for run-integration-tests.sh, which this script runs: the same stack, started by
# tests/Screenshots/ScreenshotsTest.php, which tests/Integration (the default PHPUnit run) does not include.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
cd "$SCRIPT_DIR"

OUT=docs/screenshots
# What screenshots.mjs takes; a missing one means the walk-through did not get that far.
EXPECTED=(
    01-module-loader-upload
    02-module-loader-install
    03-module-loader-commit
    04-module-loader-installed
    05-admin-konnek-section
    06-subscriptions-empty
    07-subscription-form
    08-subscription-saved
    09-subscription-edit-form
    10-test-message-accepted
    11-test-message-refused
    12-subscriptions-list
    13-lead-created
    14-deliveries-sent
    15-admin-failed-count
    16-deliveries-failed
    17-deliveries-sending-again
    18-deliveries-sent-again
    19-settings
    20-module-loader-update-upload
    21-module-loader-update-ready
    22-module-loader-updated
    23-export-script
    24-import-script
    25-imported-subscriptions
    26-module-loader-uninstall
)
RUN=(tests/Screenshots --filter testTheBrowserWalksThroughTheAddOnAndPhotographsIt)
if [ "${1:-}" = --suitecrm-7 ]; then
    OUT=docs/screenshots/suitecrm-7
    EXPECTED=(
        00-admin-menu
        01-module-loader-upload
        02-module-loader-install
        03-module-loader-commit
        04-module-loader-installed
        05-admin-konnek-section
        06-subscriptions-empty
    )
    RUN=(--suitecrm-7 tests/Screenshots --filter testTheBrowserInstallsTheAddOnInSuiteCrm7AndPhotographsIt)
fi

# No picture of an earlier run may stand in for one this run did not take.
mkdir -p "$OUT"
rm -f "$OUT"/*.png

bash run-integration-tests.sh "${RUN[@]}"

missing=0
for name in "${EXPECTED[@]}"; do
    if [ ! -s "$OUT/$name.png" ]; then
        echo "missing or empty: $OUT/$name.png" >&2
        missing=1
    fi
done
if [ "$missing" -ne 0 ]; then
    exit 1
fi
ls -l "$OUT"/*.png
