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
# same Docker stack. The lock is the folder <state>/run.lock, made with an atomic mkdir. It
# holds three files: pid (written last, so a folder with a pid is complete), started (the
# start time `ps` reports for that pid) and command. A real run and --uiux-dry-run take it,
# a plain --dry-run and --help do not. It is authoritative. The pgrep probe in
# runner_pids (scripts/runner-lib.sh) only tells, cheaply and across checkouts, that a run
# is going: checking it and then starting is a race that only the lock closes.
#
# A lock is stale when its pid is gone, or is alive with a different start time (the pid was
# reused, for example after a reboot). A process the user may not signal still counts as alive.
# Only calls that exist on both macOS and GNU systems are used: mkdir, mv, kill -0 and ps.

runner_lock_dir() { printf '%s/run.lock' "$STATE_DIR"; }

# The start time of a process as ps prints it, with the spaces squeezed. Nothing for a pid that is gone.
runner_proc_start() { # pid
    ps -o lstart= -p "$1" 2>/dev/null | sed 's/^ *//; s/ *$//; s/  */ /g' || true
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

# Prints "free", "held <pid>" or "stale <pid>" (the pid is "unknown" for a folder with no usable pid).
# It reads only. A folder without a pid may be one that is being written at this moment, so wait
# a second before calling it stale.
runner_lock_state() {
    local dir pid started
    dir=$(runner_lock_dir)
    [ -d "$dir" ] || { echo free; return 0; }
    pid=$(runner_lock_pid "$dir")
    if [ "$pid" = unknown ]; then
        sleep 1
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

# Takes the lock for this process ($$) and records the command line given. Returns 0 when it holds
# the lock. Returns 1 when a live run holds it, and sets LOCK_HOLDER to that run's pid. A stale lock
# is renamed to run.lock.stale.<pid>.<n>, which has one winner when runs race for it, and then
# removed: the only deletion this script does besides releasing its own lock.
runner_lock_acquire() { # command-line
    local dir state pid aside attempt=0
    dir=$(runner_lock_dir)
    mkdir -p "$STATE_DIR"
    while [ "$attempt" -lt 20 ]; do
        attempt=$((attempt + 1))
        if mkdir "$dir" 2>/dev/null; then
            printf '%s\n' "$1" >"$dir/command"
            runner_proc_start "$$" >"$dir/started"
            printf '%s\n' "$$" >"$dir/pid"
            return 0
        fi
        state=$(runner_lock_state)
        case "$state" in
            free) continue ;;
            held*)
                LOCK_HOLDER=${state#held }
                return 1
                ;;
        esac
        pid=${state#stale }
        aside="$dir.stale.$$.$attempt"
        mv "$dir" "$aside" 2>/dev/null || continue
        if [ "$(runner_lock_pid "$aside")" != "$pid" ]; then
            # The lock changed hands between the check and the rename, so what was moved is a live
            # run's lock. Put it back. If the name was taken meanwhile, leave it where it is.
            if mkdir "$dir" 2>/dev/null; then
                mv "$aside"/* "$dir"/ 2>/dev/null || true
                rmdir "$aside" 2>/dev/null || true
            fi
            continue
        fi
        rm -rf "$aside"
    done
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
