#!/bin/bash
# Exports the subscriptions of the konnek webhooks add-on from a SuiteCRM into a file, or imports such a file, with
# any installed version of the add-on, including 1.0.0, which has no export of its own.
# Usage: konnek-webhooks-settings.sh export|import <file> [--container NAME] [--suitecrm-root PATH]
#   export  writes every subscription, with its key and signing secret in plain text, to <file> (mode 600)
#   import  creates the subscriptions of <file> that SuiteCRM does not have yet: same name, module and address = same
#   --container NAME       SuiteCRM runs in this Docker container; PHP runs inside it through docker exec
#   --suitecrm-root PATH   the SuiteCRM folder (SuiteCRM 8: the one holding public/ and bin/; SuiteCRM 7.15: the one
#                          holding config.php); default: /var/www/html in a container, the current folder otherwise
# It puts the add-on's own export and import PHP into a random folder of SuiteCRM, runs it there as the owner of
# SuiteCRM's files (the web server user), and deletes the folder again, on failure too. The file never lands in
# SuiteCRM: export prints to this script, import reads from its standard input.
# The release script carries the PHP at its end, as base64 inside the here-document that closes the script
# (build-settings-script.sh puts it there). Run from a checkout, it takes the PHP from suitecrm-webhooks/include.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" &>/dev/null && pwd)"
PAYLOAD_FILES=(KonnekWebhooksSubscriptionBackup.php export_subscriptions.php import_subscriptions.php)
ADD_ON_MARKER=custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php

command="" file="" container="" root="" server_user="" dir="" work=""

usage() {
    echo "Usage: konnek-webhooks-settings.sh export|import <file> [--container NAME] [--suitecrm-root PATH]" >&2
    exit 2
}

fail() {
    echo "konnek-webhooks-settings.sh: $*" >&2
    exit 1
}

# Runs a command where SuiteCRM's files are, as their owner; the standard input goes through.
as_server() {
    if [ -n "$container" ]; then
        if [ -n "$server_user" ]; then
            docker exec -i -u "$server_user" "$container" "$@"
        else
            docker exec -i "$container" "$@"
        fi
    elif [ -n "$server_user" ] && [ "$(id -u)" -eq 0 ]; then
        runuser -u "$server_user" -- "$@"
    else
        "$@"
    fi
}

unpack_payload() { # unpack_payload <folder>
    local payload
    payload="$(awk '/^__PAYLOAD__$/ { inside = 0 } inside { print } /^: <<.__PAYLOAD__.$/ { inside = 1 }' "$0")"
    if [ -n "$payload" ]; then
        base64 -d <<<"$payload" | tar -xz -C "$1"
        return
    fi
    local name
    for name in "${PAYLOAD_FILES[@]}"; do
        cp "$SCRIPT_DIR/suitecrm-webhooks/include/$name" "$1/" || fail "no PHP to put into SuiteCRM: use the script from the release"
    done
}

cleanup() {
    if [ -n "$dir" ]; then
        as_server rm -rf "$dir" || echo "konnek-webhooks-settings.sh: could not delete $dir, delete it by hand" >&2
    fi
    if [ -n "$work" ]; then
        rm -rf "$work"
    fi
    dir="" work=""
}

parse_arguments() {
    command="${1:-}"
    file="${2:-}"
    case "$command" in
        export | import) ;;
        *) usage ;;
    esac
    [ -n "$file" ] || usage
    shift 2
    while [ $# -gt 0 ]; do
        case "$1" in
            --container) [ $# -ge 2 ] && [ -n "$2" ] || usage; container="$2" ;;
            --suitecrm-root) [ $# -ge 2 ] && [ -n "$2" ] || usage; root="$2" ;;
            *) usage ;;
        esac
        shift 2
    done
}

# The folder of SuiteCRM's legacy code: public/legacy of a SuiteCRM 8, all of a SuiteCRM 7. Fails unless it is one, and
# unless the add-on is installed in it.
find_legacy() {
    if [ -n "$container" ]; then
        docker inspect --format '{{.State.Running}}' "$container" >/dev/null 2>&1 || fail "container $container is not running"
        root="${root:-/var/www/html}"
    else
        root="$(cd "${root:-.}" 2>/dev/null && pwd)" || fail "${root:-.} is not a SuiteCRM 8 folder or a SuiteCRM 7 one"
    fi
    legacy="$root/public/legacy"
    as_server test -f "$legacy/config.php" || legacy="$root"
    server_user="$(as_server stat -c %U "$legacy/config.php" 2>/dev/null)" || fail "$root is not a SuiteCRM 8 folder (it has no public/legacy/config.php) or a SuiteCRM 7 one (no config.php)"
    as_server test -f "$legacy/$ADD_ON_MARKER" || fail "the konnek webhooks add-on is not installed in $root"
}

run_export() {
    local status=0
    if ! (umask 077 && : >"$file") || ! chmod 600 "$file"; then
        fail "cannot write $file"
    fi
    as_server php "$dir/export_subscriptions.php" </dev/null >"$file" || status=$?
    if [ "$status" -ne 0 ]; then
        rm -f "$file"
        exit "$status"
    fi
    echo "Wrote $file. It holds live keys and signing secrets: keep it like a password and delete it after use." >&2
}

main() {
    parse_arguments "$@"
    if [ "$command" = import ]; then
        [ -r "$file" ] || fail "cannot read $file"
    fi
    find_legacy

    work="$(mktemp -d)"
    unpack_payload "$work"
    dir="$legacy/custom/include/konnek_settings_$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')"
    as_server mkdir "$dir"
    local name
    for name in "${PAYLOAD_FILES[@]}"; do
        as_server sh -c 'cat > "$0"' "$dir/$name" <"$work/$name"
    done

    if [ "$command" = export ]; then
        run_export
    else
        as_server php "$dir/import_subscriptions.php" - <"$file"
    fi
}

trap cleanup EXIT
trap 'cleanup; exit 130' INT TERM
main "$@"
: <<'__PAYLOAD__'
__PAYLOAD__
