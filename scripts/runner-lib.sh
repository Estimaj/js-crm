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

# Moves the runner's build worktree to the current origin/main, so a run starts from an up-to-date
# main: its bootstrap installs main's dependencies, and a new stack roots at main. Call it after
# runner_init, while no run is going. It refuses when origin cannot be fetched, so a run never starts
# from a main it could not check, and when the worktree has changes that a checkout would carry along
# or lose. Branches are refs and stay as they are. The main checkout is not touched.
runner_sync_main() {
    git -C "$ROOT" fetch --quiet --prune origin \
        || die "could not fetch origin, so the runner cannot start from an up-to-date main. Check the connection and run this again."
    git -C "$ROOT" rev-parse --verify --quiet origin/main >/dev/null \
        || die "origin/main does not exist after the fetch, so there is no main to start from."
    # No worktree yet: implement-stack creates it at origin/main.
    [ -e "$DEFAULT_WORKTREE/.git" ] || return 0
    if [ -n "$(git -C "$DEFAULT_WORKTREE" status --porcelain)" ]; then
        die "the build worktree $DEFAULT_WORKTREE has uncommitted changes, so it cannot move to origin/main. Commit, stash or discard them there, then run this again."
    fi
    git -C "$DEFAULT_WORKTREE" checkout --quiet --detach origin/main \
        || die "could not move $DEFAULT_WORKTREE to origin/main"
}

# Prints the pids of running scripts/implement-stack.sh processes, lowest first. This is a quick
# check that works across checkouts and can race a run that is just starting; the run lock in
# scripts/runner-paths.sh is the authority on whether a run holds the repository.
# The pattern anchors at the start of the command line, so the shell that launched
# a run, or a shell that merely mentions the script, does not match.
# RUNNER_PIDS_MARKER is a test-only seam. When it is set, only a run whose command line also holds that
# word counts, so the Lint suite does not see the runs other people have going on this Mac. The word may
# hold only letters, digits, - and _, because it is spliced into the pattern unescaped. Any other value is
# ignored with a warning, and then every run counts, so a bad marker can never hide a run. Nothing in
# production sets it, and then every run on the machine counts.
runner_pids() {
    local pattern='^((/[^ ]*/)?(bash|sh|zsh) )?(\./|/[^ ]*/)?scripts/implement-stack\.sh( |$)'
    if [ -n "${RUNNER_PIDS_MARKER:-}" ]; then
        if runner_marker_valid "$RUNNER_PIDS_MARKER"; then
            pattern="$pattern.*$RUNNER_PIDS_MARKER"
        else
            echo "warning: RUNNER_PIDS_MARKER holds a character other than a letter, digit, - or _, so it is ignored and every run counts" >&2
        fi
    fi
    pgrep -f "$pattern" 2>/dev/null | sort -n || true
}

# True when the value is made only of ASCII letters, digits, - and _. The check runs in the C locale, so
# the ranges mean what they say in every locale. The "." appended before the test keeps a trailing newline
# from being dropped by command substitution: a value with one leaves something other than "." behind.
runner_marker_valid() { # value
    local rest
    rest=$(printf '%s.' "$1" | LC_ALL=C tr -d 'A-Za-z0-9_-')
    [ "$rest" = . ]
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
