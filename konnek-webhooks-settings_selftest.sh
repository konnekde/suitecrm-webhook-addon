#!/bin/bash
# Pure-bash self-check for konnek-webhooks-settings.sh: its argument handling, the checks it makes before it touches
# SuiteCRM, and that it leaves nothing behind in SuiteCRM, on success or on failure. A fake SuiteCRM folder and a fake
# `php` stand in for SuiteCRM; the script runs from this checkout, so it takes the PHP from suitecrm-webhooks/include.
# No Docker, no SuiteCRM. The fixtures live in a temp dir and are removed on exit.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
SETTINGS="$SCRIPT_DIR/konnek-webhooks-settings.sh"
fixtures="$(mktemp -d)"
trap 'rm -rf "$fixtures"' EXIT

fail=0
root="$fixtures/suitecrm"
legacy="$root/public/legacy"
addon="$legacy/custom/include/konnek_webhooks"
export FAKE_PHP_LOG="$fixtures/php.log" FAKE_PHP_STDIN="$fixtures/php.stdin"
document='{"format_version":1,"subscriptions":[]}'

expect() { # expect <description> <command...>: passes when the command succeeds
    local description="$1"
    shift
    if "$@"; then
        echo "ok: $description"
    else
        echo "FAIL: $description" >&2
        fail=1
    fi
}

# The script's status in $status, what it printed on both streams in $printed.
run_settings() {
    printed="$(bash "$SETTINGS" "$@" 2>&1)"
    status=$?
    echo "$printed" >"$fixtures/printed"
}

mkdir -p "$fixtures/bin" "$addon"
touch "$legacy/config.php" "$addon/KonnekWebhooksSubscriptionForm.php"
# The script a fake php was given, what the folder of that script holds, then what the real one would print.
cat >"$fixtures/bin/php" <<'PHP'
#!/bin/bash
{ echo "$1"; ls "$(dirname "$1")"; } >"$FAKE_PHP_LOG"
case "$(basename "$1")" in
    export_subscriptions.php)
        [ -z "${FAKE_PHP_FAILS:-}" ] || { echo "fake php fails" >&2; exit 3; }
        echo '{"format_version":1,"subscriptions":[]}'
        ;;
    import_subscriptions.php)
        cat >"$FAKE_PHP_STDIN"
        echo "created 0, skipped 0"
        ;;
esac
PHP
chmod +x "$fixtures/bin/php"
export PATH="$fixtures/bin:$PATH"

for args in "" "frobnicate x.json" "export" "import" "export x.json --bogus" "export x.json --container" "export x.json --suitecrm-root"; do
    read -ra words <<<"$args"
    run_settings "${words[@]}"
    expect "arguments '$args' -> exit 2" test "$status" -eq 2
    expect "arguments '$args' -> the usage" grep -q '^Usage: konnek-webhooks-settings.sh export|import <file>' "$fixtures/printed"
done

run_settings export "$fixtures/out.json" --suitecrm-root "$fixtures/nothing"
expect "a folder that is no SuiteCRM 8 -> exit 1" test "$status" -eq 1
expect "a folder that is no SuiteCRM 8 -> a message" grep -q 'is not a SuiteCRM 8 folder' "$fixtures/printed"

mv "$addon/KonnekWebhooksSubscriptionForm.php" "$fixtures/form.php"
run_settings export "$fixtures/out.json" --suitecrm-root "$root"
expect "SuiteCRM without the add-on -> exit 1" test "$status" -eq 1
expect "SuiteCRM without the add-on -> a message" grep -q 'add-on is not installed' "$fixtures/printed"
expect "SuiteCRM without the add-on -> no file written" test ! -e "$fixtures/out.json"
mv "$fixtures/form.php" "$addon/KonnekWebhooksSubscriptionForm.php"

run_settings export "$fixtures/out.json" --suitecrm-root "$root"
expect "export succeeds" test "$status" -eq 0
expect "export writes what the PHP printed" test "$(cat "$fixtures/out.json")" = "$document"
expect "export file is readable by its owner only" test "$(stat -c %a "$fixtures/out.json")" = 600
expect "export runs the PHP from a random folder beside konnek_webhooks" grep -q "^$legacy/custom/include/konnek_settings_[0-9a-f]\{16\}/export_subscriptions.php\$" "$FAKE_PHP_LOG"
expect "the folder holds the three files" test "$(tail -n +2 "$FAKE_PHP_LOG" | tr '\n' ' ')" = 'KonnekWebhooksSubscriptionBackup.php export_subscriptions.php import_subscriptions.php '
expect "export leaves nothing in SuiteCRM" test -z "$(find "$legacy" -name 'konnek_settings_*')"

chmod 644 "$fixtures/out.json"
FAKE_PHP_FAILS=1 run_settings export "$fixtures/out.json" --suitecrm-root "$root"
expect "a failing PHP -> the script fails the same way" test "$status" -eq 3
expect "a failing export leaves no half-written file" test ! -e "$fixtures/out.json"
expect "a failing export leaves nothing in SuiteCRM" test -z "$(find "$legacy" -name 'konnek_settings_*')"

echo "$document" >"$fixtures/in.json"
run_settings import "$fixtures/in.json" --suitecrm-root "$root"
expect "import succeeds" test "$status" -eq 0
expect "import prints what the PHP printed" test "$printed" = "created 0, skipped 0"
expect "import hands the file over on the standard input" cmp -s "$fixtures/in.json" "$FAKE_PHP_STDIN"
expect "import leaves nothing in SuiteCRM" test -z "$(find "$legacy" -name 'konnek_settings_*')"

# SuiteCRM 7: the folder itself holds what SuiteCRM 8 keeps in public/legacy.
run_settings export "$fixtures/out7.json" --suitecrm-root "$legacy"
expect "export from a SuiteCRM 7 folder succeeds" test "$status" -eq 0
expect "export from a SuiteCRM 7 folder runs the PHP in that folder" grep -q "^$legacy/custom/include/konnek_settings_[0-9a-f]\{16\}/export_subscriptions.php\$" "$FAKE_PHP_LOG"
expect "export leaves nothing in SuiteCRM 7" test -z "$(find "$legacy" -name 'konnek_settings_*')"

run_settings import "$fixtures/missing.json" --suitecrm-root "$root"
expect "import of a file that is not there -> exit 1" test "$status" -eq 1
expect "import of a file that is not there -> a message" grep -q 'cannot read' "$fixtures/printed"

exit "$fail"
