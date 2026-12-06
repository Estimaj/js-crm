#!/usr/bin/env bash
#
# Reports where the stacked implementation runner is: whether it is running, what
# it is on now, which tickets are stacked, failed or stopped, and the next step.
# It reads the state folder and the process list and changes nothing.
#
# Usage: scripts/runner-status.sh             report on the runner
#        scripts/runner-status.sh spec N      the same, plus the tickets of spec N
#        scripts/runner-status.sh --running   exit 0 while a run is going, 1 when not

set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=runner-lib.sh
source "$here/runner-lib.sh"

runner_init
runner_legacy_guard warn "$REPO"
pids=$(runner_pids)
first_pid=$(head -n 1 <<<"$pids")

if [ "${1:-}" = --running ]; then
    [ -n "$pids" ] || exit 1
    echo "running, pid $first_pid"
    exit 0
fi

spec=""
if [ $# -gt 0 ]; then
    [ "$1" = spec ] && [ $# -eq 2 ] || { echo "usage: scripts/runner-status.sh [spec N | --running]" >&2; exit 2; }
    spec=$2
fi

active=$(runner_active_issue)
latest=$(runner_latest)
issues=""
[ -z "$latest" ] || issues=$(runner_issues)

if [ -n "$pids" ]; then
    started=$(ps -o lstart= -p "$first_pid" | sed 's/^ *//; s/ *$//; s/  */ /g')
    echo "Runner: running (pid $first_pid, started $started)"
else
    echo "Runner: not running"
fi
if [ -f "$STATE_DIR/run.log" ]; then echo "Log: $STATE_DIR/run.log"; else echo "Log: none yet"; fi
# The run lock is what stops a second run. This only reports it: a stale lock is taken over by the next run.
lock=$(runner_lock_state)
case "$lock" in
    held*) echo "Run lock: held by pid ${lock#held }" ;;
    stale*) echo "Run lock: stale, left by pid ${lock#stale }. The next run takes it over." ;;
esac

# What the run is doing now: the newest log file under the issue it is on.
if [ -n "$pids" ] && [ -n "$active" ]; then
    last=$(find "$STATE_DIR/issue-$active" -name '*.log' -type f -exec stat -f '%m %N' {} + 2>/dev/null \
        | sort -rn | head -n 1 || true)
    echo
    if [ -n "$last" ]; then
        mtime=${last%% *}
        file=${last#* }
        echo "Now: #$active, $(basename "$(dirname "$file")")/$(basename "$file"), $(( ($(date +%s) - mtime) / 60 )) min ago"
        echo "     $(tail -n 1 "$file" | cut -c1-160)"
    else
        echo "Now: #$active (no log yet)"
    fi
fi

echo
echo "Stack:"
if [ -z "$latest" ]; then
    echo "  nothing stacked or started yet"
else
    while IFS=$'\t' read -r n st _ url; do
        case "$st" in
            stacked) label=stacked ;;
            failed) label=failed ;;
            in_progress)
                if [ -n "$pids" ] && [ "$n" = "$active" ]; then label=running; else label=stopped; fi
                ;;
            *) label=$st ;;
        esac
        title=$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .title' <<<"$issues" | tr '\t' ' ')
        printf '  #%-5s %-9s %s %s\n' "$n" "$label" "$title" "$url"
    done <<<"$latest"
fi

failed=$(awk -F'\t' '$2 == "failed" { print $1 }' <<<"$latest")
for n in $failed; do
    reason=$(sed -n '2,$p' "$STATE_DIR/issue-$n/failed-comment.md" 2>/dev/null | awk 'NF' | head -n 1 || true)
    echo "Failed: #$n. ${reason:-no reason recorded}"
done

if [ -n "$spec" ]; then
    resolved=$("$here/runner-resolve.sh" spec "$spec")
    echo
    echo "Spec #$spec: $(head -n 1 <<<"$resolved" | cut -f3)"
    tail -n +2 <<<"$resolved" | while IFS=$'\t' read -r n st title; do
        printf '  #%-5s %-12s %s\n' "$n" "$st" "$title"
    done
fi

echo
if [ -n "$pids" ]; then
    echo "Next: the run is still going. Check again later with /runner-status."
elif [ -n "$active" ]; then
    echo "Next: the run stopped during #$active. Start it again with the same target in /runner-start to resume."
elif [ -n "$failed" ]; then
    echo "Next: fix #$(head -n 1 <<<"$failed") by hand if needed, then start it again with /runner-start."
elif [ -z "$latest" ]; then
    echo "Next: start a spec or ticket with /runner-start."
else
    echo "Next: nothing is running or waiting. Merge the stacked PRs bottom-up, each one's base is the branch below it."
fi
