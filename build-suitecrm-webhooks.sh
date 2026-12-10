#!/bin/bash
# Builds the SuiteCRM add-on zip that Admin -> Module Loader installs: manifest.php at the zip root.
# Usage: build-suitecrm-webhooks.sh [add-on folder]   (default: suitecrm-webhooks next to this script)
# The zip lands in target/ next to this script, named after the folder, and its path is printed.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
ADDON_DIR="${1:-$SCRIPT_DIR/suitecrm-webhooks}"

if [ ! -f "$ADDON_DIR/manifest.php" ]; then
    echo "$(basename "$ADDON_DIR") has no manifest.php yet: $ADDON_DIR" >&2
    exit 1
fi

ZIP_DIR="$SCRIPT_DIR/target"
mkdir -p "$ZIP_DIR"
ZIP="$(cd "$ZIP_DIR" && pwd)/$(basename "$ADDON_DIR").zip"
rm -f "$ZIP"
(cd "$ADDON_DIR" && zip -qr "$ZIP" .)
echo "$ZIP"
