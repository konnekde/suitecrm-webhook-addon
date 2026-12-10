#!/bin/bash
# Makes the screenshots the README shows: a real browser (Playwright's official image, Chromium) walks through the
# add-on in a real SuiteCRM 8 - installs it in the Module Loader, subscribes, tests, changes records, fails, sends again,
# removes it - with a MockServer standing in for konnek. The PNG files land in docs/screenshots/, numbered in story order.
# Usage: make-screenshots.sh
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
    09-test-message-accepted
    10-test-message-refused
    11-subscriptions-list
    12-lead-created
    13-deliveries-sent
    14-admin-failed-count
    15-deliveries-failed
    16-deliveries-sending-again
    17-deliveries-sent-again
    18-settings
    19-module-loader-uninstall
)

# No picture of an earlier run may stand in for one this run did not take.
mkdir -p "$OUT"
rm -f "$OUT"/*.png

bash run-integration-tests.sh tests/Screenshots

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
