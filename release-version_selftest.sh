#!/bin/bash
# Pure-bash self-check for release-version.sh: it refuses anything but patch|minor|major, derives the
# next version from the highest vX.Y.Z git tag (1.0.0 for the first release), writes
# it and today's UTC date into suitecrm-webhooks/manifest.php, and prints only the version. No SuiteCRM.
# The fixture git repo lives in a temp dir and is removed on exit.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
RELEASE="$SCRIPT_DIR/release-version.sh"
fixtures="$(mktemp -d)"
trap 'rm -rf "$fixtures"' EXIT

fail=0
repo="$fixtures/repo"
manifest="$repo/suitecrm-webhooks/manifest.php"
today="$(date -u +%F)"

check() { # check <description> <condition-exit-status> [detail]
    if [ "$2" -eq 0 ]; then
        echo "ok: $1"
    else
        echo "FAIL: $1${3:+, $3}" >&2
        fail=1
    fi
}

write_manifest() { # write_manifest [version] (default: the 0.0.0 placeholder the repo keeps)
    cat >"$manifest" <<PHP
<?php
\$manifest = array(
    'name' => 'konnek webhooks',
    'published_date' => '2026-10-23',
    'version' => '${1:-0.0.0}',
);
PHP
}

new_repo() {
    rm -rf "$repo"
    mkdir -p "$repo/suitecrm-webhooks"
    git -C "$repo" init -q
    git -C "$repo" config user.email selftest@example.invalid
    git -C "$repo" config user.name selftest
    write_manifest
    git -C "$repo" add -A
    git -C "$repo" commit -q -m fixture
}

new_repo
original="$(cat "$manifest")"

for args in "" "bogus" "Patch"; do
    if message="$(bash "$RELEASE" ${args:+"$args"} "$repo" 2>&1 >/dev/null)"; then
        check "argument '$args' -> non-zero" 1 "got zero"
    else
        check "argument '$args' -> non-zero" 0
    fi
    [ "$(wc -l <<<"$message")" -eq 1 ] && grep -q 'patch|minor|major' <<<"$message"
    check "argument '$args' -> one-line message naming patch|minor|major" $? "got: $message"
    [ "$(cat "$manifest")" = "$original" ]
    rc=$?
    check "argument '$args' -> manifest unchanged" "$rc"
done

new_repo
out="$(bash "$RELEASE" patch "$repo" 2>&1)"
[ "$out" = "1.0.0" ]
rc=$?
check "no tags -> prints 1.0.0" "$rc" "got: $out"
grep -qxF "    'version' => '1.0.0'," "$manifest"
check "no tags -> version line is 1.0.0" $?
grep -qxF "    'published_date' => '$today'," "$manifest"
check "no tags -> date line is today (UTC)" $?
grep -qxF "    'name' => 'konnek webhooks'," "$manifest"
check "no tags -> other lines unchanged" $?

new_repo
for tag in v1.0.0 v1.2.3 v9.9 v2.0.0-rc1; do
    git -C "$repo" tag "$tag"
done
for case in patch:1.2.4 minor:1.3.0 major:2.0.0; do
    bump="${case%%:*}"
    expected="${case##*:}"
    write_manifest
    out="$(bash "$RELEASE" "$bump" "$repo" 2>&1)"
    [ "$out" = "$expected" ]
    rc=$?
    check "$bump -> prints $expected" "$rc" "got: $out"
    grep -qxF "    'version' => '$expected'," "$manifest"
    check "$bump -> manifest version line is $expected" $?
    grep -qxF "    'published_date' => '$today'," "$manifest"
    check "$bump -> manifest date line is today (UTC)" $?
    [ "$(wc -l <"$manifest")" -eq 6 ] && grep -qxF "    'name' => 'konnek webhooks'," "$manifest"
    check "$bump -> rest of the manifest unchanged" $?
done

new_repo
printf '%s\n' '<?php' "    'published_date' => '2026-10-23'," >"$manifest"
before="$(cat "$manifest")"
if message="$(bash "$RELEASE" patch "$repo" 2>&1)"; then
    check "manifest without version line -> non-zero" 1 "got zero"
else
    check "manifest without version line -> non-zero" 0
fi
[ "$(wc -l <<<"$message")" -eq 1 ] && [ -n "$message" ]
rc=$?
check "manifest without version line -> one-line message" "$rc" "got: $message"
[ "$(cat "$manifest")" = "$before" ]
check "manifest without version line -> manifest unchanged" $?

if [ "$fail" -eq 0 ]; then
    echo "release-version_selftest: PASS"
else
    echo "release-version_selftest: FAIL" >&2
    exit 1
fi
