#!/bin/bash
# Builds the script an administrator downloads from a release: konnek-webhooks-settings.sh with the add-on's export
# and import PHP inside the here-document that closes it, so that the one file does the job on a SuiteCRM whose installed
# add-on has no export of its own. The PHP is the add-on's own files, read here, never written twice by hand.
# Usage: build-settings-script.sh [output folder]   (default: target/ next to this script)
# The script lands in the folder and its path is printed.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
OUT_DIR="${1:-$SCRIPT_DIR/target}"
PHP_DIR="$SCRIPT_DIR/suitecrm-webhooks/include"

mkdir -p "$OUT_DIR"
OUT="$(cd "$OUT_DIR" && pwd)/konnek-webhooks-settings.sh"
{
    sed '$d' "$SCRIPT_DIR/konnek-webhooks-settings.sh"
    tar -czf - -C "$PHP_DIR" KonnekWebhooksSubscriptionBackup.php export_subscriptions.php import_subscriptions.php | base64
    echo __PAYLOAD__
} >"$OUT"
chmod +x "$OUT"
echo "$OUT"
