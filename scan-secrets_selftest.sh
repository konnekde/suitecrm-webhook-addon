#!/bin/bash
# Pure-bash self-check for scan-secrets.sh: a clean git repo and a clean plain directory pass; a fake
# secret in the working tree (uncommitted), or committed once and removed again later, fails the scan.
# With --staged only what is staged counts, and the .githooks/pre-commit hook (installed as a symlink, as
# in a real clone) refuses a commit that stages a secret and lets a clean one through.
# Needs Docker and the pinned gitleaks image, nothing else. The fake token is assembled at runtime from
# parts so this file never contains a rule-matching string itself. Fixtures live in a temp dir and are
# removed on exit.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
SCAN="$SCRIPT_DIR/scan-secrets.sh"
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

# A GitHub PAT shape: "ghp_" + 36 alphanumerics, built from parts.
fake_token() { printf '%s%s%s' "ghp_" "aB3dE5gH7jK9" "mN1pQ3sT5vX7zA9cD1fG3hJ5"; }

new_repo() { # new_repo <dir>   a git repo with one commit of a harmless file
    mkdir -p "$1"
    git -C "$1" init -q
    git -C "$1" config user.email selftest@example.invalid
    git -C "$1" config user.name selftest
    echo "hello" >"$1/harmless.txt"
    git -C "$1" add -A
    git -C "$1" commit -q -m fixture
}

new_repo "$fixtures/clean_repo"
bash "$SCAN" "$fixtures/clean_repo" >/dev/null 2>&1
check "clean git repo -> zero" $?

new_repo "$fixtures/worktree_secret"
echo "token=$(fake_token)" >"$fixtures/worktree_secret/config.txt"
if out="$(bash "$SCAN" "$fixtures/worktree_secret" 2>&1)"; then
    check "uncommitted secret in the working tree -> non-zero" 1 "got zero"
else
    check "uncommitted secret in the working tree -> non-zero" 0
fi
grep -q 'leaks found' <<<"$out"
check "uncommitted secret in the working tree -> gitleaks reports the leak" $? "got: $out"

new_repo "$fixtures/history_secret"
echo "token=$(fake_token)" >"$fixtures/history_secret/config.txt"
git -C "$fixtures/history_secret" add -A
git -C "$fixtures/history_secret" commit -q -m "add secret"
git -C "$fixtures/history_secret" rm -q config.txt
git -C "$fixtures/history_secret" commit -q -m "remove secret"
if out="$(bash "$SCAN" "$fixtures/history_secret" 2>&1)"; then
    check "secret only in an earlier commit -> non-zero" 1 "got zero"
else
    check "secret only in an earlier commit -> non-zero" 0
fi
grep -q 'leaks found' <<<"$out"
check "secret only in an earlier commit -> gitleaks reports the leak" $? "got: $out"

mkdir -p "$fixtures/plain_dir"
echo "hello" >"$fixtures/plain_dir/harmless.txt"
bash "$SCAN" "$fixtures/plain_dir" >/dev/null 2>&1
check "clean plain directory (not a git repo) -> zero" $?

install_hook() { # install_hook <repo dir>   the hook as symlink, like in a real clone; no global hooksPath
    mkdir -p "$1/.githooks"
    cp "$SCRIPT_DIR/.githooks/pre-commit" "$1/.githooks/pre-commit"
    cp "$SCAN" "$1/scan-secrets.sh"
    ln -sf ../../.githooks/pre-commit "$1/.git/hooks/pre-commit"
    git -C "$1" config core.hooksPath "$1/.git/hooks"
}

new_repo "$fixtures/staged_secret"
install_hook "$fixtures/staged_secret"
echo "token=$(fake_token)" >"$fixtures/staged_secret/config.txt"
git -C "$fixtures/staged_secret" add config.txt
if out="$(bash "$fixtures/staged_secret/scan-secrets.sh" --staged "$fixtures/staged_secret" 2>&1)"; then
    check "--staged with a staged secret -> non-zero" 1 "got zero"
else
    check "--staged with a staged secret -> non-zero" 0
fi
grep -q 'leaks found' <<<"$out"
check "--staged with a staged secret -> gitleaks reports the leak" $? "got: $out"
head="$(git -C "$fixtures/staged_secret" rev-parse HEAD)"
if out="$(git -C "$fixtures/staged_secret" commit -q -m "add secret" 2>&1)"; then
    check "commit staging a secret -> refused" 1 "got zero"
else
    check "commit staging a secret -> refused" 0
fi
[ "$(git -C "$fixtures/staged_secret" rev-parse HEAD)" = "$head" ]
rc=$?
check "commit staging a secret -> HEAD unchanged" "$rc"
grep -q 'commit stopped: gitleaks found a secret in the staged changes' <<<"$out"
check "commit staging a secret -> one-line reason" $? "got: $out"

new_repo "$fixtures/staged_clean"
install_hook "$fixtures/staged_clean"
echo "more" >"$fixtures/staged_clean/another.txt"
git -C "$fixtures/staged_clean" add another.txt
out="$(git -C "$fixtures/staged_clean" commit -q -m "clean" 2>&1)"
check "commit staging a clean file -> succeeds" $? "got: $out"

new_repo "$fixtures/unstaged_secret"
install_hook "$fixtures/unstaged_secret"
echo "token=$(fake_token)" >"$fixtures/unstaged_secret/untracked.txt"
echo "more" >"$fixtures/unstaged_secret/another.txt"
git -C "$fixtures/unstaged_secret" add another.txt
out="$(git -C "$fixtures/unstaged_secret" commit -q -m "clean" 2>&1)"
check "secret only in an untracked file, clean file committed -> succeeds" $? "got: $out"

mkdir -p "$fixtures/bin_without_scanners"
for tool in git dirname; do
    ln -s "$(command -v "$tool")" "$fixtures/bin_without_scanners/$tool"
done
if out="$(PATH="$fixtures/bin_without_scanners" "$BASH" "$SCAN" --staged "$fixtures/plain_dir" 2>&1)"; then
    check "neither gitleaks nor docker -> non-zero" 1 "got zero"
else
    check "neither gitleaks nor docker -> non-zero" 0
fi
[ "$(wc -l <<<"$out")" -eq 1 ] && grep -q 'gitleaks or Docker' <<<"$out"
check "neither gitleaks nor docker -> one-line install hint" $? "got: $out"

if [ "$fail" -eq 0 ]; then
    echo "scan-secrets_selftest: PASS"
else
    echo "scan-secrets_selftest: FAIL" >&2
    exit 1
fi
