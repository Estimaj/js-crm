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
