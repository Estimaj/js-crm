#!/usr/bin/env bash
#
# Keeps the main checkout's `main` current. .claude/settings.json runs it when a Claude Code session
# starts, and what it prints is added to that session's context.
#
# It only ever fast-forwards. It never discards, stashes or merges: when main cannot move forward,
# because uncommitted or ignored files would be overwritten or main has commits of its own, it says
# why and changes nothing. A session started from inside a git command, such as the pre-commit docs
# agent, changes nothing either: moving main then would break the commit being made. While a stacked run holds the run lock it leaves main alone, because the run
# reads scripts from the main checkout. It always exits 0, so it cannot stop a session from starting.

# git sets these for its hooks, and they would also point the commands below at the wrong checkout.
[ -z "${GIT_DIR:-}${GIT_INDEX_FILE:-}" ] || exit 0

# shellcheck source=scripts/runner-paths.sh
source "$(dirname "${BASH_SOURCE[0]}")/runner-paths.sh"

cd "${CLAUDE_PROJECT_DIR:-$PWD}" 2>/dev/null || exit 0
runner_paths 2>/dev/null || exit 0
export GIT_TERMINAL_PROMPT=0

lock=$(runner_lock_state)
[ "${lock%% *}" != held ] || exit 0

if ! git -C "$MAIN_ROOT" fetch --quiet origin main 2>/dev/null; then
    echo "sync-main: could not fetch origin, so local main may be behind origin/main."
    exit 0
fi

behind=$(git -C "$MAIN_ROOT" rev-list --count main..origin/main 2>/dev/null) || exit 0
[ "$behind" -gt 0 ] || exit 0
before=$(git -C "$MAIN_ROOT" rev-parse main)

if [ "$(git -C "$MAIN_ROOT" branch --show-current)" = main ]; then
    if ! error=$(git -C "$MAIN_ROOT" merge --ff-only --no-autostash --no-overwrite-ignore --quiet origin/main 2>&1); then
        echo "sync-main: main is $behind commit(s) behind origin/main and was NOT updated. Tell the user. Git said:"
        printf '%s\n' "$error" | head -12
        exit 0
    fi
# The main checkout is on another branch, so only the main ref moves. git refuses a non fast-forward.
elif ! git -C "$MAIN_ROOT" fetch --quiet . origin/main:main 2>/dev/null; then
    echo "sync-main: main is $behind commit(s) behind origin/main and was NOT updated: it has its own commits or is checked out in another worktree. Tell the user."
    exit 0
fi

echo "sync-main: main moved forward $behind commit(s) to origin/main."
changed=$(git -C "$MAIN_ROOT" diff --name-only "$before" main -- composer.lock package-lock.json database/migrations)
if [ -n "$changed" ]; then
    echo "sync-main: these changed, so the main checkout may need its dependencies installed or its database migrated:"
    printf '%s\n' "$changed" | head -12
fi
