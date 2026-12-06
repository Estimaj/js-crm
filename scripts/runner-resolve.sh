#!/usr/bin/env bash
#
# Works out what a runner target means, and the status of each ticket in it.
#
# Usage: scripts/runner-resolve.sh [spec | issue] <N | N,N,...>
#   A bare number is a ticket when its body has a "## Parent" section and a spec
#   when it does not. "spec" or "issue" says which one it is. A spec's tickets are
#   its sub-issues, or else the tickets whose "## Parent" section names it.
#
# Prints a header line (kind, number, title), then one row per ticket (number,
# status, title), lowest number first. Statuses:
#   queued       ready for the runner
#   failed       failed earlier; the runner retries it from its branch
#   interrupted  in progress when a run stopped; the runner resumes it
#   running      in progress in the run going now
#   stacked      done
#   closed       closed, so skipped
#   not-ready    no ready-for-agent label, so skipped
#   no-parent    no "## Parent" section, so skipped
#   missing      no such issue, so skipped
# The runner takes queued, failed and interrupted tickets.

set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=runner-lib.sh
source "$here/runner-lib.sh"

usage() {
    awk 'NR > 1 && /^#/ { sub(/^# ?/, ""); print; next } NR > 1 { exit }' "$0" >&2
    exit 2
}

kind=""
case "${1:-}" in
    spec | issue)
        kind=$1
        shift
        ;;
esac
[ $# -eq 1 ] || usage
target=${1#\#}
[[ "$target" =~ ^[0-9]+(,[0-9]+)*$ ]] || usage

runner_init
runner_legacy_guard warn "$REPO"
issues=$(runner_issues)
run_active=0
[ -z "$(runner_pids)" ] || run_active=1
active=$(runner_active_issue)
latest=$(runner_latest)

# The sub-issues of a spec, or else the tickets whose "## Parent" section names it.
children_of() {
    local out
    out=$(gh api --paginate "repos/$REPO/issues/$1/sub_issues" --jq '.[].number' 2>/dev/null || true)
    if [ -z "$out" ]; then
        out=$(jq -r --argjson n "$1" '.[] | select(.parent_refs | index($n) != null) | .number' <<<"$issues")
    fi
    printf '%s\n' "$out" | sed '/^$/d' | sort -n -u
}

# Prints the status of one ticket.
ticket_status() {
    local n=$1 obj st
    obj=$(jq -c --argjson n "$n" '.[] | select(.number == $n)' <<<"$issues")
    if [ -z "$obj" ]; then echo missing; return; fi
    if [ "$(jq -r .state <<<"$obj")" != OPEN ]; then echo closed; return; fi
    if [ "$(jq -r .ready <<<"$obj")" != true ]; then echo not-ready; return; fi
    if [ "$(jq -r .parent <<<"$obj")" != true ]; then echo no-parent; return; fi
    st=$(awk -F'\t' -v n="$n" '$1 == n { print $2 }' <<<"$latest")
    case "$st" in
        stacked | failed) echo "$st" ;;
        in_progress)
            if [ "$run_active" -eq 1 ] && [ "$n" = "$active" ]; then echo running; else echo interrupted; fi
            ;;
        *) echo queued ;;
    esac
}

if [[ "$target" == *,* ]]; then
    [ -z "$kind" ] || [ "$kind" = issue ] || usage
    kind=issues
    numbers=$(tr ',' '\n' <<<"$target" | sort -n -u)
    printf 'issues\t-\t%s tickets\n' "$(wc -l <<<"$numbers" | tr -d ' ')"
else
    obj=$(jq -c --argjson n "$target" '.[] | select(.number == $n)' <<<"$issues")
    [ -n "$obj" ] || die "no issue #$target in $REPO"
    if [ "$kind" = spec ] || { [ -z "$kind" ] && [ "$(jq -r .parent <<<"$obj")" != true ]; }; then
        kind=spec
        numbers=$(children_of "$target")
        [ -n "$numbers" ] || die "spec #$target has no tickets: no sub-issues and no \"## Parent\" section names it. Give the ticket numbers instead."
    else
        kind=ticket
        numbers=$target
    fi
    printf '%s\t%s\t%s\n' "$kind" "$target" "$(jq -r .title <<<"$obj" | tr '\t' ' ')"
fi

for n in $numbers; do
    title=$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .title' <<<"$issues" | tr '\t' ' ')
    printf '%s\t%s\t%s\n' "$n" "$(ticket_status "$n")" "${title:-(not found)}"
done
