#!/usr/bin/env bash
#
# Starts scripts/implement-stack.sh for the tickets given, and logs its output, with a
# timestamp on each line, to <state dir>/run.log. It refuses while a run is already going.
# It replaces itself with the runner, so a caller that runs this in the background is told
# when the run ends.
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
[ -z "$(runner_pids)" ] || die "a run is already going. Check it with /runner-status."

mkdir -p "$STATE_DIR"
printf '\n=== runner started %s: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >>"$STATE_DIR/run.log"
echo "Runner started for $2. Log: $STATE_DIR/run.log"
cd "$ROOT"
# Every line of run.log gets a timestamp. The timestamping loop runs beside the runner, and the
# exec keeps the runner's own pid, so runner_pids and a caller waiting on this run still work.
exec > >(while IFS= read -r line || [ -n "$line" ]; do printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$line"; done >>"$STATE_DIR/run.log") 2>&1
exec scripts/implement-stack.sh "$@"
