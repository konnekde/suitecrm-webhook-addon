#!/bin/bash
# Pure-bash self-check for build-suitecrm-webhooks.sh: it refuses an add-on without manifest.php, and
# zips one with it so manifest.php sits at the zip root. No Maven, no SuiteCRM. The zips land in
# target/ next to this script, named after the fixture folder, and are removed on exit.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
BUILD="$SCRIPT_DIR/build-suitecrm-webhooks.sh"
ZIPS="$SCRIPT_DIR/target"
fixtures="$(mktemp -d)"
trap 'rm -rf "$fixtures" "$ZIPS/selftest_no_manifest.zip" "$ZIPS/selftest_addon.zip"' EXIT

fail=0

mkdir -p "$fixtures/selftest_no_manifest/modules"
if message="$(bash "$BUILD" "$fixtures/selftest_no_manifest" 2>&1)"; then
    echo "FAIL: expected non-zero for an add-on without manifest.php, got zero" >&2
    fail=1
else
    echo "ok: no manifest.php -> non-zero"
fi

if grep -q 'no manifest.php yet' <<<"$message" && [ "$(wc -l <<<"$message")" -eq 1 ]; then
    echo "ok: no manifest.php -> one-line message"
else
    echo "FAIL: expected a one-line 'no manifest.php yet' message, got: $message" >&2
    fail=1
fi

if [ -e "$ZIPS/selftest_no_manifest.zip" ]; then
    echo "FAIL: a zip was produced for an add-on without manifest.php" >&2
    fail=1
else
    echo "ok: no manifest.php -> no zip"
fi

mkdir -p "$fixtures/selftest_addon/modules/Thing"
echo '<?php' >"$fixtures/selftest_addon/manifest.php"
echo '<?php' >"$fixtures/selftest_addon/modules/Thing/Thing.php"
built="$(bash "$BUILD" "$fixtures/selftest_addon" 2>&1)"
entries="$(unzip -Z1 "$ZIPS/selftest_addon.zip" 2>/dev/null)"

if grep -qxF 'manifest.php' <<<"$entries"; then
    echo "ok: manifest.php at the zip root"
else
    echo "FAIL: manifest.php not at the zip root, entries: $entries" >&2
    fail=1
fi

if grep -qxF 'modules/Thing/Thing.php' <<<"$entries"; then
    echo "ok: nested path preserved"
else
    echo "FAIL: modules/Thing/Thing.php not in zip, entries: $entries" >&2
    fail=1
fi

if [ "$built" = "$(cd "$ZIPS" && pwd)/selftest_addon.zip" ]; then
    echo "ok: prints the zip path"
else
    echo "FAIL: expected the zip path on stdout, got: $built" >&2
    fail=1
fi

if [ "$fail" -eq 0 ]; then
    echo "build-suitecrm-webhooks_selftest: PASS"
else
    echo "build-suitecrm-webhooks_selftest: FAIL" >&2
    exit 1
fi
