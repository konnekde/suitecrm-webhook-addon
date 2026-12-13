#!/bin/bash
# Pure-bash self-check for build-suitecrm-webhooks.sh: it refuses an add-on without manifest.php or without a
# version in it, and zips one with both so manifest.php and the LICENSE sit at the zip root, in a zip named after the
# folder and the manifest's version. No Maven, no SuiteCRM. The zips land in target/ next to this script and are
# removed on exit.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
BUILD="$SCRIPT_DIR/build-suitecrm-webhooks.sh"
ZIPS="$SCRIPT_DIR/target"
fixtures="$(mktemp -d)"
trap 'rm -rf "$fixtures" "$ZIPS"/selftest_*.zip "$ZIPS"/selftest_*.zip.sha256' EXIT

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

if compgen -G "$ZIPS/selftest_no_manifest*.zip" >/dev/null; then
    echo "FAIL: a zip was produced for an add-on without manifest.php" >&2
    fail=1
else
    echo "ok: no manifest.php -> no zip"
fi

mkdir -p "$fixtures/selftest_no_version"
echo '<?php' >"$fixtures/selftest_no_version/manifest.php"
if message="$(bash "$BUILD" "$fixtures/selftest_no_version" 2>&1)"; then
    echo "FAIL: expected non-zero for a manifest without a version, got zero" >&2
    fail=1
elif grep -q "no 'version' line" <<<"$message" && ! compgen -G "$ZIPS/selftest_no_version*.zip" >/dev/null; then
    echo "ok: no version in the manifest -> non-zero, no zip"
else
    echo "FAIL: expected a \"no 'version' line\" message and no zip, got: $message" >&2
    fail=1
fi

mkdir -p "$fixtures/selftest_addon/modules/Thing"
printf "<?php\n\$manifest = [\n    'version' => '2.3.4',\n];\n" >"$fixtures/selftest_addon/manifest.php"
echo '<?php' >"$fixtures/selftest_addon/modules/Thing/Thing.php"
built="$(bash "$BUILD" "$fixtures/selftest_addon" 2>&1)"
entries="$(unzip -Z1 "$ZIPS/selftest_addon-2.3.4.zip" 2>/dev/null)"

if grep -qxF 'manifest.php' <<<"$entries"; then
    echo "ok: manifest.php at the zip root"
else
    echo "FAIL: manifest.php not at the zip root, entries: $entries" >&2
    fail=1
fi

if unzip -p "$ZIPS/selftest_addon-2.3.4.zip" LICENSE 2>/dev/null | cmp -s - "$SCRIPT_DIR/LICENSE"; then
    echo "ok: this repository's LICENSE at the zip root"
else
    echo "FAIL: this repository's LICENSE not at the zip root, entries: $entries" >&2
    fail=1
fi

if grep -qxF 'modules/Thing/Thing.php' <<<"$entries"; then
    echo "ok: nested path preserved"
else
    echo "FAIL: modules/Thing/Thing.php not in zip, entries: $entries" >&2
    fail=1
fi

if [ "$built" = "$(cd "$ZIPS" && pwd)/selftest_addon-2.3.4.zip" ]; then
    echo "ok: prints the zip path, named after the folder and the manifest's version"
else
    echo "FAIL: expected the zip path on stdout, got: $built" >&2
    fail=1
fi

if [ "$(cat "$ZIPS/selftest_addon-2.3.4.zip.sha256" 2>/dev/null)" = "$(cd "$ZIPS" && sha256sum selftest_addon-2.3.4.zip)" ]; then
    echo "ok: the zip's SHA-256 beside it, as sha256sum prints it"
else
    echo "FAIL: expected selftest_addon-2.3.4.zip.sha256 with the zip's sha256sum line" >&2
    fail=1
fi

if [ "$fail" -eq 0 ]; then
    echo "build-suitecrm-webhooks_selftest: PASS"
else
    echo "build-suitecrm-webhooks_selftest: FAIL" >&2
    exit 1
fi
