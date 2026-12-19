#!/usr/bin/env bash
#
# Where the stacked runner keeps its files. Sourced by scripts/runner-lib.sh and
# scripts/implement-stack.sh, never run on its own, so the two cannot disagree on a path.
# Nothing here runs when the file is sourced: every path is worked out inside a function,
# because the tests source the runner outside a repository.
#
# The runner's files belong to the repository, not to the checkout it was started from.
# They are keyed on the main checkout, the working tree that owns the .git directory:
#
#   <main>/.runner/                      state.tsv, run.log, bootstrap.log, run.lock, issue-<n>/
#   <main>/.claude/worktrees/runner/     the build worktree (the default of --worktree)
#
# The main checkout is found with git's common directory, not with --show-toplevel.
# Desktop starts runs from session worktrees under <main>/.claude/worktrees/ and deletes
# them later, and state written relative to the toplevel would be lost with them. When the
# common directory is not named .git (a repository with a separate git dir, or a bare
# one) the toplevel is used instead. See docs/adr/0009-runner-state-lives-in-the-repo.md.

# Prints the root of the main checkout, as a physical path. Fails outside a repository.
runner_main_root() {
    local common top
    if ! common=$(git rev-parse --path-format=absolute --git-common-dir 2>/dev/null); then
        echo "error: not inside a git repository, so the runner cannot tell where its state lives" >&2
        return 1
    fi
    # An old git ignores --path-format and prints it back, which is not an absolute path.
    case "$common" in
        /*) ;;
        *) common="" ;;
    esac
    if [ "$(basename "${common:-x}")" = .git ]; then
        (cd "$(dirname "$common")" && pwd -P)
    else
        top=$(git rev-parse --show-toplevel 2>/dev/null) || {
            echo "error: not inside a git working tree, so the runner cannot tell where its state lives" >&2
            return 1
        }
        (cd "$top" && pwd -P)
    fi
}

# Sets MAIN_ROOT, STATE_DIR, STATE_FILE and DEFAULT_WORKTREE for the repository the current
# directory belongs to. It creates nothing.
runner_paths() {
    MAIN_ROOT=$(runner_main_root) || return 1
    STATE_DIR="$MAIN_ROOT/.runner"
    STATE_FILE="$STATE_DIR/state.tsv"
    DEFAULT_WORKTREE="$MAIN_ROOT/.claude/worktrees/runner"
}

# ---------------------------------------------------------------- run lock
#
# One run at a time per repository, because every run builds in the same worktree and the
# same Docker stack. The lock is the folder <state>/run.lock. It holds three files: pid (written
# last), started (the start time `ps` reports for that pid) and command. The folder is built whole
# in <state>/run.lock.new.<pid> and then renamed into place, so it never exists half written: a
# run that finds a lock sees all three files or none. A real run and --uiux-dry-run take it, a
# plain --dry-run and --help do not. It is authoritative. The pgrep probe in runner_pids
# (scripts/runner-lib.sh) only tells, cheaply and across checkouts, that a run is going: checking
# it and then starting is a race that only the lock closes.
#
# A lock is stale when its pid is gone, or is alive with a different start time (the pid was reused,
# for example after a reboot). A process the user may not signal still counts as alive.
# Only calls that exist on both macOS and GNU systems are used: mkdir, mv, kill -0, ps and find.

runner_lock_dir() { printf '%s/run.lock' "$STATE_DIR"; }

# The start time of a process as ps prints it, with the spaces squeezed. Nothing for a pid that is gone.
# ps writes the time in the caller's locale and time zone, and the lock is written by one run and
# read by another, perhaps from a Desktop task, cron or ssh with a different LC_ALL or TZ. So both
# are fixed here, and this is the only place that asks ps for the time: the value stored in the lock
# and the value it is compared with must come from the same call.
runner_proc_start() { # pid
    LC_ALL=C TZ=UTC ps -o lstart= -p "$1" 2>/dev/null | sed 's/^ *//; s/ *$//; s/  */ /g' || true
}

# kill -0 fails with EPERM for another user's process too, so ask ps before calling a pid gone.
runner_pid_alive() { # pid
    kill -0 "$1" 2>/dev/null || [ -n "$(ps -o pid= -p "$1" 2>/dev/null)" ]
}

# The pid a lock folder holds, or "unknown" when it holds none or something that is not a number.
runner_lock_pid() { # lock-dir
    local pid
    pid=$(cat "$1/pid" 2>/dev/null || true)
    case "$pid" in
        '' | *[!0-9]*) echo unknown ;;
        *) echo "$pid" ;;
    esac
}

# The two waits the tests shorten. RUNNER_TEST_SEAMS is set only by the Lint suite's sandbox
# (tests/Unit/Lint/Concerns/RunnerSandbox.php), so production always gets the floor on the settle wait,
# and a 0 or a negative value in the environment cannot skip it. The reap pause has no floor: its default
# is 0.1 s, and a floor of a second would slow every retry in production.

# Prints the seconds runner_lock_state waits before it calls a folder without a pid stale
# (RUNNER_LOCK_SETTLE_SECONDS, default 1). Outside the tests the value must be at least 1: a smaller,
# negative or malformed one gives 1. In the tests any plain number from 0 up is used as given. awk does the
# comparison in the C locale, so "0.5" means the same in every locale.
runner_settle_seconds() {
    local floor=1
    [ -z "${RUNNER_TEST_SEAMS:-}" ] || floor=0
    LC_ALL=C awk -v v="${RUNNER_LOCK_SETTLE_SECONDS:-1}" -v floor="$floor" 'BEGIN {
        if (v ~ /^[0-9]+([.][0-9]+)?$/ && v + 0 >= floor) print v
        else print 1
    }'
}

# Prints the seconds runner_lock_reap pauses for (RUNNER_LOCK_REAP_PAUSE_SECONDS, default 0.1). A value
# that is not a positive plain number, such as 0, a negative one or text, gives the default.
runner_reap_pause_seconds() {
    LC_ALL=C awk -v v="${RUNNER_LOCK_REAP_PAUSE_SECONDS:-0.1}" 'BEGIN {
        if (v ~ /^[0-9]+([.][0-9]+)?$/ && v + 0 > 0) print v
        else print "0.1"
    }'
}

# Prints "free", "held <pid>" or "stale <pid>" (the pid is "unknown" for a folder with no usable pid).
# It reads only. A lock is renamed into place whole, so a folder without a pid is not one being written:
# it is a leftover from an earlier version of this script or a bare mkdir. Wait a second before calling
# it stale anyway, in case such an older run is still writing it (runner_settle_seconds gives that wait).
runner_lock_state() {
    local dir pid started
    dir=$(runner_lock_dir)
    [ -d "$dir" ] || { echo free; return 0; }
    pid=$(runner_lock_pid "$dir")
    if [ "$pid" = unknown ]; then
        sleep "$(runner_settle_seconds)"
        pid=$(runner_lock_pid "$dir")
        [ "$pid" != unknown ] || { echo "stale unknown"; return 0; }
    fi
    runner_pid_alive "$pid" || { echo "stale $pid"; return 0; }
    started=$(cat "$dir/started" 2>/dev/null || true)
    if [ -n "$started" ] && [ "$started" != "$(runner_proc_start "$pid")" ]; then
        echo "stale $pid"
        return 0
    fi
    echo "held $pid"
}

# Builds a complete lock folder at $1 for this process ($$), with the command line $2. The pid goes last.
runner_lock_build() { # dir command-line
    rm -rf "$1"
    mkdir "$1" 2>/dev/null || return 1
    printf '%s\n' "$2" >"$1/command" || return 1
    runner_proc_start "$$" >"$1/started" || return 1
    printf '%s\n' "$$" >"$1/pid" || return 1
}

# Renames the folder built at $1 to $2, the lock. Returns 0 only when $2 is now this process's lock. mv
# cannot refuse an existing folder: it moves $1 inside it, so that is looked for afterwards and undone.
# The pid in $2 settles it, because a nested copy that a reaper moved away with its folder leaves no
# trace of $1 anywhere.
runner_lock_publish() { # built-dir lock-dir
    local name
    name=$(basename "$1")
    [ -e "$2" ] || mv "$1" "$2" 2>/dev/null || true
    if [ ! -e "$1" ] && [ ! -e "$2/$name" ] && [ "$(runner_lock_pid "$2")" = "$$" ]; then
        return 0
    fi
    rm -rf "$2/$name" "$1"
    return 1
}

# Removes a stale lock. Only one run does it at a time, holding the folder run.lock.reaping, and it looks
# at the lock again once it holds that: a stale folder cannot change or go away except by this, so what
# it renames aside is the folder it judged. Renaming first and checking afterwards cannot work, because
# between the first look and the rename another run may have taken the lock and written its own folder,
# and that one would be moved. A run that finds the guard taken waits a moment and looks again. A guard
# older than a minute belongs to a run that died inside this function, and is removed.
runner_lock_reap() {
    local dir guard aside
    dir=$(runner_lock_dir)
    guard="$dir.reaping"
    aside="$dir.stale.$$"
    if ! mkdir "$guard" 2>/dev/null; then
        find "$guard" -maxdepth 0 -mmin +1 -exec rmdir {} \; 2>/dev/null || true
        sleep "$(runner_reap_pause_seconds)"
        return 0
    fi
    case "$(runner_lock_state)" in
        stale*)
            rm -rf "$aside"
            if mv "$dir" "$aside" 2>/dev/null; then
                rm -rf "$aside"
            fi
            ;;
    esac
    rmdir "$guard" 2>/dev/null || true
}

# Takes the lock for this process ($$) and records the command line given. Returns 0 when it holds
# the lock. Returns 1 when a live run holds it, and sets LOCK_HOLDER to that run's pid. A stale lock
# is renamed to run.lock.stale.<pid> by runner_lock_reap, which has one winner, and then removed: the
# only deletion this script does besides releasing its own lock and clearing its own scratch folders.
# When runs race for a stale lock, the rename of a built folder into place is what picks the winner.
runner_lock_acquire() { # command-line
    local dir tmp state attempt=0
    dir=$(runner_lock_dir)
    tmp="$dir.new.$$"
    mkdir -p "$STATE_DIR"
    while [ "$attempt" -lt 20 ]; do
        attempt=$((attempt + 1))
        if [ ! -d "$tmp" ] && ! runner_lock_build "$tmp" "$1"; then
            rm -rf "$tmp"
            break
        fi
        if runner_lock_publish "$tmp" "$dir"; then
            return 0
        fi
        state=$(runner_lock_state)
        case "$state" in
            free) continue ;;
            held*)
                rm -rf "$tmp"
                LOCK_HOLDER=${state#held }
                return 1
                ;;
        esac
        runner_lock_reap
    done
    rm -rf "$tmp"
    LOCK_HOLDER=unknown
    return 1
}

# Releases the lock when this process holds it. Rename first, so the lock is gone in one step.
runner_lock_release() {
    local dir
    dir=$(runner_lock_dir)
    [ "$(runner_lock_pid "$dir")" = "$$" ] || return 0
    mv "$dir" "$dir.released.$$" 2>/dev/null || return 0
    rm -rf "$dir.released.$$"
}

# ---------------------------------------------------------------- legacy guard
#
# Before ADR 0009 the runner kept its state in a sibling folder named after the checkout it ran
# from, and built in a sibling worktree. The runner would now ignore both without a word, so a
# leftover with rows in it stops a real run, the UI/UX replay and runner-start. runner-status,
# runner-resolve and a plain --dry-run only warn. This is the one place that still names the old
# layout; tests/Unit/Lint/RunnerOldPathsLintTest.php allows that here and in the ADR.

# Prints one line per leftover: "state<TAB>path<TAB>rows" for an old state folder with rows,
# "empty<TAB>path<TAB>" for one without, and "worktree<TAB>path<TAB>" for an old build worktree.
# A state folder counts when its name starts with the main checkout's folder name, or when one of
# its rows holds a pull request of this repository, so another repository's folder is left alone.
runner_legacy_scan() { # main-root repo
    local main=$1 repo=$2 parent name dir base rows own path real
    parent=$(dirname "$main")
    name=$(basename "$main")
    for dir in "$parent"/*-implement-stack; do
        [ -d "$dir" ] || continue
        base=$(basename "$dir")
        rows=0
        [ ! -f "$dir/state.tsv" ] || rows=$(grep -c . "$dir/state.tsv" || true)
        own=0
        case "$base" in "$name"-*) own=1 ;; esac
        if [ "$own" -eq 0 ] && [ -n "$repo" ] && [ -f "$dir/state.tsv" ] \
            && grep -qF "github.com/$repo/pull/" "$dir/state.tsv"; then
            own=1
        fi
        [ "$own" -eq 1 ] || continue
        if [ "$rows" -gt 0 ]; then
            printf 'state\t%s\t%s\n' "$dir" "$rows"
        else
            printf 'empty\t%s\t\n' "$dir"
        fi
    done
    while IFS= read -r path; do
        path=${path#worktree }
        real=$(cd "$path" 2>/dev/null && pwd -P) || real=$path
        [ "$real" != "$main" ] || continue
        case "$real" in
            "$main"/.claude/worktrees/*) continue ;;
            *-stack) printf 'worktree\t%s\t\n' "$real" ;;
        esac
    done < <(git -C "$main" worktree list --porcelain 2>/dev/null | grep '^worktree ' || true)
}

# Reports the leftovers of the old layout on stderr, after runner_paths. With "refuse" it returns 1
# when a state folder with rows or an old build worktree exists, so the caller stops. An old folder
# without rows is a warning in either mode, and "warn" never returns 1.
runner_legacy_guard() { # refuse|warn repo
    local mode=$1 kind path detail blocked=0 label
    while IFS=$'\t' read -r kind path detail; do
        [ -n "$kind" ] || continue
        case "$kind" in
            state)
                label="old runner state in $path ($detail row$([ "$detail" = 1 ] || echo s)), which the runner no longer reads. Its state is now in $STATE_DIR."
                ;;
            worktree)
                label="old runner build worktree at $path. The runner now builds in $DEFAULT_WORKTREE."
                ;;
            *)
                label="empty old runner state folder $path. It can be removed."
                ;;
        esac
        if [ "$mode" = refuse ] && [ "$kind" != empty ]; then
            printf 'error: %s\n' "$label" >&2
            blocked=1
        else
            printf 'warning: %s\n' "$label" >&2
        fi
    done < <(runner_legacy_scan "$MAIN_ROOT" "$2")
    if [ "$blocked" -eq 1 ]; then
        echo "The runner stops here until the old state is moved by hand. See docs/adr/0009-runner-state-lives-in-the-repo.md." >&2
        return 1
    fi
}
