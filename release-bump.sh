#!/bin/bash
# Derives the semver bump the next release of the SuiteCRM add-on needs from its Conventional Commits.
# Usage: release-bump.sh [repo dir]   (default repo dir: next to this script)
# Reads the commits since the highest vX.Y.Z git tag (all commits when there is none) and prints exactly
# one word: major (a `type!:` subject or a BREAKING CHANGE / BREAKING-CHANGE footer), minor (feat),
# patch (fix) or none (anything else, or no commits). Fails only when the directory is not a git repo.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
REPO_DIR="${1:-$SCRIPT_DIR}"

git -C "$REPO_DIR" rev-parse --git-dir >/dev/null

last="$(git -C "$REPO_DIR" tag --list 'v*' --sort=-v:refname | { grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' || true; } | sed -n 1p)"
range="${last:+$last..}HEAD"

bump=none
while IFS= read -r -d '' message; do
    subject="${message%%$'\n'*}"
    if [[ "$subject" =~ ^[a-z]+(\([^\)]*\))?!: ]] || grep -qE '^BREAKING[ -]CHANGE:' <<<"$message"; then
        bump=major
        break
    elif [[ "$subject" =~ ^feat(\([^\)]*\))?: ]]; then
        bump=minor
    elif [[ "$subject" =~ ^fix(\([^\)]*\))?: ]] && [ "$bump" = none ]; then
        bump="patch"
    fi
done < <(git -C "$REPO_DIR" log -z --format=%B "$range")

echo "$bump"
