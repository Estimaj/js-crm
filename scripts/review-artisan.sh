#!/usr/bin/env bash
#
# The one way the UI/UX reviewer reaches the stack's database: it runs a
# `review:` console command inside this ticket's own stack container, and nothing
# else. The commands are in app/Console/Review (review:create, review:find,
# review:reset).
#
# Usage: REVIEW_STACK=<compose project> REVIEW_LOG_DIR=<round folder> \
#        scripts/review-artisan.sh review:<command> [arguments...]
#
#   REVIEW_STACK    the Compose project of the ticket's own stack, js-crm-<worktree
#                   folder>. The runner sets it. Anything else is refused.
#   REVIEW_LOG_DIR  the round's folder. Every call, refused or run, is appended to
#                   review-artisan.log there with its arguments and result.
#
# It refuses, and says why:
#   - a command outside the review: family,
#   - an option that changes the target or the app environment (--env, --database),
#   - a stack that is not this worktree's own,
#   - an APP_ENV in .env that is not local or testing.
#
# See docs/agents/environments.md.

set -euo pipefail

# The target is always this worktree. A caller's STACK_ROOT would point the stack
# name and .env at another folder, and DOCKER_HOST, DOCKER_CONTEXT and COMPOSE_FILE
# would point `compose exec` at another daemon or stack, so none of them is kept.
unset STACK_ROOT REVIEW_TEST_STACK_ROOT DOCKER_HOST DOCKER_CONTEXT COMPOSE_FILE

# stack-up.sh only defines functions when sourced.
# shellcheck source=stack-up.sh
. "$(dirname "${BASH_SOURCE[0]}")/stack-up.sh"

LOG_FILE=""

# Appends one entry to the round's log.
record() { # outcome detail
    [ -n "$LOG_FILE" ] || return 0
    # One line per call: tabs and line breaks inside the arguments or the result are flattened.
    printf '%s\t%s\t%s\t%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$1" \
        "$(printf '%s ' "${ARGS[@]:-}" | tr '\t\n' '  ' | sed 's/ $//')" \
        "$(printf '%s' "$2" | tr '\t\n' ' |')" >>"$LOG_FILE"
}

refuse() {
    record refused "$*"
    printf 'error: %s\n' "$*" >&2
    exit 2
}

ARGS=("$@")

[ -n "${REVIEW_LOG_DIR:-}" ] || die "REVIEW_LOG_DIR is not set, so the call cannot be logged."
[ -d "$REVIEW_LOG_DIR" ] || die "REVIEW_LOG_DIR is not a folder: $REVIEW_LOG_DIR"
LOG_FILE=$REVIEW_LOG_DIR/review-artisan.log

[ $# -ge 1 ] || refuse "usage: review-artisan.sh review:<command> [arguments...]"
case "$1" in
    review:[a-z]*) ;;
    *) refuse "only review: commands run here, and '$1' is not one." ;;
esac
[[ "$1" =~ ^review:[a-z-]+$ ]] || refuse "'$1' is not a valid review: command name."

for arg in "$@"; do
    case "$arg" in
        --env* | --database*)
            refuse "'$arg' would change the target or the app environment, which the review: commands do not allow." ;;
    esac
done

STACK_NAME=$(stack_name)
[ -n "${REVIEW_STACK:-}" ] || refuse "REVIEW_STACK is not set, so there is no target. The target must be $STACK_NAME."
[ "$REVIEW_STACK" = "$STACK_NAME" ] \
    || refuse "'$REVIEW_STACK' is not this ticket's own stack. The target must be $STACK_NAME."

[ -f "$ENV_FILE" ] || refuse ".env not found in $ROOT, so the app environment is unknown."
app_env=$(env_get APP_ENV)
case "$app_env" in
    local | testing) ;;
    *) refuse "APP_ENV is '${app_env:-unset}'. The review: commands run only in local or testing." ;;
esac

status=0
out=$(compose exec -T laravel.test php artisan "$@" 2>&1) || status=$?
record "exit $status" "$out"
printf '%s\n' "$out"
exit "$status"
