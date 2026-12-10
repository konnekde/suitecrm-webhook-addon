#!/bin/bash
# Pure-bash self-check for release-bump.sh: it reads the Conventional Commits since the highest vX.Y.Z git
# tag (all commits when there is none) and prints exactly one word: major (a `!:` subject or a BREAKING
# CHANGE footer), minor (feat), patch (fix) or none. Non-semver tags are ignored; outside a git repo it
# fails. No SuiteCRM. The fixture git repo lives in a temp dir and is removed on exit.
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
BUMP="$SCRIPT_DIR/release-bump.sh"
fixtures="$(mktemp -d)"
trap 'rm -rf "$fixtures"' EXIT

fail=0
repo="$fixtures/repo"

check() { # check <description> <condition-exit-status> [detail]
    if [ "$2" -eq 0 ]; then
        echo "ok: $1"
    else
        echo "FAIL: $1${3:+, $3}" >&2
        fail=1
    fi
}

new_repo() {
    rm -rf "$repo"
    mkdir -p "$repo"
    git -C "$repo" init -q
    git -C "$repo" config user.email selftest@example.invalid
    git -C "$repo" config user.name selftest
}

commit() { # commit <subject> [body]
    git -C "$repo" commit -q --allow-empty -m "$1" ${2:+-m "$2"}
}

expect() { # expect <description> <expected word>
    local out
    out="$(bash "$BUMP" "$repo" 2>&1)"
    local status=$?
    [ "$status" -eq 0 ] && [ "$out" = "$2" ]
    check "$1 -> $2" $? "got status $status: $out"
}

new_repo
commit "feat: first"
expect "no tags, one feat" minor

new_repo
commit "feat: first"
git -C "$repo" tag v1.0.0
expect "tag with no commits after it" none

commit "fix: x"
expect "tag, then fix" patch
commit "feat(scope): y"
expect "then feat(scope)" minor
commit "fix!: z"
expect "then fix!" major

new_repo
commit "feat: first"
git -C "$repo" tag v1.0.0
commit "chore: a" "BREAKING CHANGE: b"
expect "chore with BREAKING CHANGE footer" major

new_repo
commit "feat: first"
git -C "$repo" tag v1.0.0
commit "chore: a" "BREAKING-CHANGE: b"
expect "chore with BREAKING-CHANGE footer" major

new_repo
commit "feat: first"
git -C "$repo" tag v1.0.0
commit "feat(api)!: reshape"
expect "scoped feat(api)!" major

new_repo
commit "feat: first"
git -C "$repo" tag v1.0.0
commit "docs: d"
commit "chore: c"
commit "refactor: r"
commit "release: v1.0.1"
commit "not conventional at all"
expect "only docs/chore/refactor/release/non-conventional after the tag" none

new_repo
commit "feat: before the tag"
git -C "$repo" tag v1.0.0
commit "fix: after the tag"
expect "feat before the tag, only fix after" patch

new_repo
commit "feat: first"
git -C "$repo" tag v1.0.0
commit "fix: after"
git -C "$repo" tag v2.0
git -C "$repo" tag v3.0.0-rc1
expect "non-semver tags v2.0 and v3.0.0-rc1 ignored" patch

new_repo
commit "fix: a"
git -C "$repo" tag v1.9.0
git -C "$repo" tag v1.10.0
commit "feat: b"
expect "highest tag by semver order, not lexical" minor

new_repo
commit "docs: body mentions feat" "feat: only in the body"
expect "feat in the body of a docs commit is not a feat" none

plain="$fixtures/plain"
mkdir -p "$plain"
if GIT_CEILING_DIRECTORIES="$fixtures" bash "$BUMP" "$plain" >/dev/null 2>&1; then
    check "not a git repo -> non-zero" 1 "got zero"
else
    check "not a git repo -> non-zero" 0
fi

if [ "$fail" -eq 0 ]; then
    echo "release-bump_selftest: PASS"
else
    echo "release-bump_selftest: FAIL" >&2
    exit 1
fi
