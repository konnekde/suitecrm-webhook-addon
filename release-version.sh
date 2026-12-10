#!/bin/bash
# Computes the next release version of the SuiteCRM add-on and stamps it into suitecrm-webhooks/manifest.php.
# Usage: release-version.sh <patch|minor|major> [repo dir]   (default repo dir: next to this script)
# The current version is the highest vX.Y.Z git tag; with no such tag the manifest's own version is the
# first release and stays as it is. The version and published_date (today, UTC) lines are rewritten,
# nothing else, and the next version (X.Y.Z, no v) is printed.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
BUMP="${1:-}"
REPO_DIR="${2:-$SCRIPT_DIR}"
MANIFEST="$REPO_DIR/suitecrm-webhooks/manifest.php"

case "$BUMP" in
    patch | minor | major) ;;
    *)
        echo "usage: release-version.sh <patch|minor|major> [repo dir]" >&2
        exit 1
        ;;
esac

VERSION_LINE="^    'version' => '[^']*',\$"
DATE_LINE="^    'published_date' => '[^']*',\$"
if ! grep -qE "$VERSION_LINE" "$MANIFEST" || ! grep -qE "$DATE_LINE" "$MANIFEST"; then
    echo "$MANIFEST lacks the 'version' or 'published_date' line" >&2
    exit 1
fi

current="$(git -C "$REPO_DIR" tag --list 'v*' --sort=-v:refname | { grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' || true; } | sed -n 1p)"
if [ -z "$current" ]; then
    next="$(sed -nE "s/^    'version' => '([^']*)',\$/\1/p" "$MANIFEST")"
else
    IFS=. read -r major minor patch <<<"${current#v}"
    case "$BUMP" in
        patch) next="$major.$minor.$((patch + 1))" ;;
        minor) next="$major.$((minor + 1)).0" ;;
        major) next="$((major + 1)).0.0" ;;
    esac
fi

stamped="$(sed -E \
    -e "s/^(    'version' => ')[^']*(',)\$/\1$next\2/" \
    -e "s/^(    'published_date' => ')[^']*(',)\$/\1$(date -u +%F)\2/" "$MANIFEST")"
printf '%s\n' "$stamped" >"$MANIFEST"
echo "$next"
