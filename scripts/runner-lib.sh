#!/usr/bin/env bash
#
# Helpers shared by scripts/runner-resolve.sh, scripts/runner-status.sh and
# scripts/runner-start.sh. Sourced, never run on its own. The paths come from
# scripts/runner-paths.sh, the file scripts/implement-stack.sh uses too.

# shellcheck source=runner-paths.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/runner-paths.sh"

die() {
    echo "error: $*" >&2
    exit 1
}

# Sets ROOT (the checkout the script runs in), REPO, MAIN_ROOT, STATE_DIR and STATE_FILE.
runner_init() {
    ROOT=$(git rev-parse --show-toplevel)
    REPO=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
    runner_paths || exit 1
}

# Prints the pids of running scripts/implement-stack.sh processes, lowest first. This is a quick
# check that works across checkouts and can race a run that is just starting; the run lock in
# scripts/runner-paths.sh is the authority on whether a run holds the repository.
# The pattern anchors at the start of the command line, so the shell that launched
# a run, or a shell that merely mentions the script, does not match.
runner_pids() {
    pgrep -f '^((/[^ ]*/)?(bash|sh|zsh) )?(\./|/[^ ]*/)?scripts/implement-stack\.sh( |$)' 2>/dev/null \
        | sort -n || true
}

# Prints the issue the last row of the state file is for, when that row says in progress.
runner_active_issue() {
    [ -f "$STATE_FILE" ] || return 0
    tail -n 1 "$STATE_FILE" | awk -F'\t' '$3 == "in_progress" { print $1 }'
}

# Prints "issue<TAB>status<TAB>branch<TAB>pr-url" for each issue in the state file,
# lowest issue first. The last row of an issue gives its status and branch, and the
# last pull request URL it has.
runner_latest() {
    [ -f "$STATE_FILE" ] || return 0
    awk -F'\t' 'NF >= 3 {
        st[$1] = $3
        br[$1] = $2
        if ($4 != "") pr[$1] = $4
    }
    END { for (n in st) printf "%s\t%s\t%s\t%s\n", n, st[n], br[n], pr[n] }' "$STATE_FILE" | sort -n
}

# Prints the issues of the repository (all states) as one JSON array. Each item has
# number, title, state, ready (labelled ready-for-agent), parent (has a "## Parent"
# section) and parent_refs (the issue numbers named inside that section).
runner_issues() {
    gh issue list --repo "$REPO" --state all --limit 1000 --json number,title,state,labels,body \
        | jq '
            def parent_section:
                (.body // "") | split("\n")
                | reduce .[] as $l ({on: false, t: []};
                    if ($l | startswith("## ")) then .on = ($l | startswith("## Parent"))
                    elif .on then .t += [$l]
                    else . end)
                | .t | join("\n");
            [ .[] | {
                number,
                title,
                state,
                ready: ([.labels[].name] | index("ready-for-agent") != null),
                parent: ((.body // "") | test("(?m)^## Parent")),
                parent_refs: [parent_section | scan("#([0-9]+)") | .[0] | tonumber]
            } ]'
}
