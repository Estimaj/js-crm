#!/usr/bin/env bash
#
# Starts scripts/implement-stack.sh for the tickets given, and logs its output, with a
# timestamp on each line, to <state dir>/run.log. It refuses while a run is already going, and
# while the old sibling state folders of the earlier layout still hold rows (see ADR 0009).
# Before it starts, it fetches origin and moves the build worktree to origin/main, and refuses if
# that cannot be done (see runner_sync_main). It replaces itself with the runner, so a caller that
# runs this in the background is told when the run ends.
#
# Usage: scripts/runner-start.sh --issues 201,202,203 [other implement-stack.sh options]
#   The tickets run in the order given. The runner skips the ones already stacked.

set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=runner-lib.sh
source "$here/runner-lib.sh"

[ "${1:-}" = --issues ] && [ -n "${2:-}" ] \
    || die "usage: scripts/runner-start.sh --issues 201,202 [options]"

runner_init
runner_legacy_guard refuse "$REPO" || exit 1
[ -z "$(runner_pids)" ] || die "a run is already going. Check it with /runner-status."
# The pgrep check above is advisory and can race a run that is just starting. The lock is the authority.
lock=$(runner_lock_state)
[ "${lock%% *}" != held ] || die "a run holds the lock (pid ${lock#held }). Check it with /runner-status."

# Start from an up-to-date main: the build worktree moves to origin/main before anything runs.
runner_sync_main

mkdir -p "$STATE_DIR"
printf '\n=== runner started %s: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >>"$STATE_DIR/run.log"
echo "Runner started for $2. Log: $STATE_DIR/run.log"
cd "$ROOT"
# Every line of run.log gets a timestamp. The timestamping loop runs beside the runner, and the
# exec keeps the runner's own pid, so runner_pids and a caller waiting on this run still work.
exec > >(while IFS= read -r line || [ -n "$line" ]; do printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$line"; done >>"$STATE_DIR/run.log") 2>&1
# The Mac must stay awake for the whole run. A sleep mid-session leaves a Claude session
# waiting on the API for hours. caffeinate holds the machine awake until this pid ends, and
# the exec below keeps the pid, so the hold lasts exactly as long as the run.
if command -v caffeinate >/dev/null 2>&1; then
    caffeinate -i -s -w $$ >/dev/null 2>&1 &
fi
exec scripts/implement-stack.sh "$@"
