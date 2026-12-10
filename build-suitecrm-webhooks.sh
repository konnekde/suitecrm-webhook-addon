#!/bin/bash
# Builds the SuiteCRM add-on zip that Admin -> Module Loader installs: manifest.php at the zip root.
# Usage: build-suitecrm-webhooks.sh [add-on folder]   (default: suitecrm-webhooks next to this script)
# The zip lands in target/ next to this script, named after the folder and the manifest's version
# (suitecrm-webhooks-1.0.1.zip), and its path is printed. The version is in the file name because SuiteCRM deletes
# the previous package file by name when a newer version is installed over it: with the same name it would delete
# the new one, and the add-on could no longer be uninstalled.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
ADDON_DIR="${1:-$SCRIPT_DIR/suitecrm-webhooks}"

if [ ! -f "$ADDON_DIR/manifest.php" ]; then
    echo "$(basename "$ADDON_DIR") has no manifest.php yet: $ADDON_DIR" >&2
    exit 1
fi

VERSION="$(sed -nE "s/^    'version' => '([^']*)',\$/\1/p" "$ADDON_DIR/manifest.php")"
if [ -z "$VERSION" ]; then
    echo "$(basename "$ADDON_DIR") manifest.php has no 'version' line: $ADDON_DIR/manifest.php" >&2
    exit 1
fi

ZIP_DIR="$SCRIPT_DIR/target"
mkdir -p "$ZIP_DIR"
ZIP="$(cd "$ZIP_DIR" && pwd)/$(basename "$ADDON_DIR")-$VERSION.zip"
rm -f "$ZIP"
(cd "$ADDON_DIR" && zip -qr "$ZIP" .)
echo "$ZIP"
