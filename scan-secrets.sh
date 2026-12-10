#!/bin/bash
# Scans the add-on for committed or about-to-be-committed secrets with gitleaks, before anything goes public.
# Usage: scan-secrets.sh [--staged] [repo dir]   (default repo dir: next to this script)
# Two scans: the git history (every commit - what goes public) and the working tree (so a secret is caught
# before it is committed). The history scan is skipped when the dir is not a git repo or has no commit yet.
# With --staged only what is staged for the next commit is scanned (the .githooks/pre-commit hook).
# gitleaks is the local binary when one is on PATH, else the pinned official image via Docker; findings
# are redacted. With neither available it fails: a secret scan that silently passes is worse than none.
# Exit 0 when the scans are clean, non-zero when one finds a leak.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
STAGED=""
if [ "${1:-}" = "--staged" ]; then
    STAGED=1
    shift
fi
REPO_DIR="$(cd "${1:-$SCRIPT_DIR}" &>/dev/null && pwd)"
IMAGE="ghcr.io/gitleaks/gitleaks:v8.30.1"

run_gitleaks() { # run_gitleaks <gitleaks args before the path>
    if command -v gitleaks &>/dev/null; then
        command gitleaks "$@" "$REPO_DIR" --redact --no-banner
    else
        docker run --rm -v "$REPO_DIR:/repo" "$IMAGE" "$@" /repo --redact --no-banner
    fi
}

if ! command -v gitleaks &>/dev/null && ! command -v docker &>/dev/null; then
    echo "scan-secrets.sh needs gitleaks or Docker: install either (https://github.com/gitleaks/gitleaks, https://docs.docker.com/get-docker/)" >&2
    exit 1
fi

if [ -n "$STAGED" ]; then
    run_gitleaks git --pre-commit --staged
    exit
fi

status=0
if git -C "$REPO_DIR" rev-parse --verify HEAD &>/dev/null; then
    run_gitleaks git || status=1
else
    echo "no git history in $REPO_DIR, skipping the history scan" >&2
fi
run_gitleaks dir || status=1
exit "$status"
