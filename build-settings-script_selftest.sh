#!/bin/bash
# Pure-bash self-check for build-settings-script.sh: the script it writes is konnek-webhooks-settings.sh followed by
# the add-on's export and import PHP, and it finds that PHP in itself when it is run away from this checkout. The
# build lands in a temp dir (target/ is not touched) and is removed on exit. No Docker, no SuiteCRM.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
BUILD="$SCRIPT_DIR/build-settings-script.sh"
fixtures="$(mktemp -d)"
trap 'rm -rf "$fixtures"' EXIT

fail=0

check() { # check <description> <condition-exit-status> [detail]
    if [ "$2" -eq 0 ]; then
        echo "ok: $1"
    else
        echo "FAIL: $1${3:+, $3}" >&2
        fail=1
    fi
}

built="$(bash "$BUILD" "$fixtures/out")"
check "the build succeeds" $? "$built"
[ "$built" = "$fixtures/out/konnek-webhooks-settings.sh" ] && [ -x "$built" ]
check "it prints the path of an executable script in the folder it was given" $? "got: $built"
sed '$d' "$SCRIPT_DIR/konnek-webhooks-settings.sh" >"$fixtures/template"
head -c "$(wc -c <"$fixtures/template")" "$built" | cmp -s - "$fixtures/template"
check "the script starts with konnek-webhooks-settings.sh, less its last line" $?

# Run from a folder with none of the add-on's files next to it, so the PHP can only come from the script itself.
mkdir -p "$fixtures/away" "$fixtures/root/public/legacy/custom/include/konnek_webhooks" "$fixtures/bin"
touch "$fixtures/root/public/legacy/config.php" "$fixtures/root/public/legacy/custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php"
cp "$built" "$fixtures/away/"
cat >"$fixtures/bin/php" <<'PHP'
#!/bin/bash
mkdir -p "$FAKE_PHP_OUT" && cp "$(dirname "$1")"/*.php "$FAKE_PHP_OUT"/
echo {}
PHP
chmod +x "$fixtures/bin/php"
FAKE_PHP_OUT="$fixtures/carried" PATH="$fixtures/bin:$PATH" bash "$fixtures/away/konnek-webhooks-settings.sh" export "$fixtures/out.json" --suitecrm-root "$fixtures/root" >/dev/null 2>&1
check "the built script runs away from the checkout" $?
for name in KonnekWebhooksSubscriptionBackup.php export_subscriptions.php import_subscriptions.php; do
    cmp -s "$fixtures/carried/$name" "$SCRIPT_DIR/suitecrm-webhooks/include/$name"
    check "it carries $name as it is in the add-on" $?
done

# The integration tests run the script with BusyBox's sed, awk, base64 and tar (the runner image), which read some
# expressions differently from GNU's: it has to unpack there too. Only checked where that image has been built.
RUNNER_IMAGE=konnek-webhook-addon-runner
if docker image inspect "$RUNNER_IMAGE" >/dev/null 2>&1; then
    rm -rf "$fixtures/carried"
    docker run --rm --user "$(id -u):$(id -g)" -v "$fixtures:$fixtures" -w "$fixtures" \
        -e FAKE_PHP_OUT="$fixtures/carried" -e PATH="$fixtures/bin:/usr/local/bin:/usr/bin:/bin" \
        "$RUNNER_IMAGE" bash "$fixtures/away/konnek-webhooks-settings.sh" export "$fixtures/out2.json" --suitecrm-root "$fixtures/root" >/dev/null 2>&1
    check "the built script runs with the runner image's BusyBox tools" $?
    for name in KonnekWebhooksSubscriptionBackup.php export_subscriptions.php import_subscriptions.php; do
        cmp -s "$fixtures/carried/$name" "$SCRIPT_DIR/suitecrm-webhooks/include/$name"
        check "it carries $name there as it is in the add-on" $?
    done
else
    echo "skip: the runner image konnek-webhook-addon-runner is not built; the BusyBox check did not run"
fi

exit "$fail"
