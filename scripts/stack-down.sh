#!/usr/bin/env bash
#
# Stops app stacks started by scripts/stack-up.sh.
#
#   scripts/stack-down.sh stop            Remove this worktree's stack (containers,
#                                         network and volumes). Other stacks and
#                                         the primary checkout are not touched.
#   scripts/stack-down.sh run -- CMD...   Run CMD, then stop this worktree's stack
#                                         whether CMD passed or failed. Exits with
#                                         CMD's status; if CMD passed but the stop
#                                         failed, exits non-zero.
#   scripts/stack-down.sh sweep           Remove every js-crm-* stack whose worktree
#                                         folder no longer exists. Stacks whose
#                                         worktree still exists are kept.
#
# Stacks are found by their Compose project name (js-crm-<worktree folder>) and
# by the working directory Compose records on the containers.
#
# See docs/agents/environments.md.

set -euo pipefail

# stack-up.sh only defines functions when sourced.
# shellcheck source=stack-up.sh
. "$(dirname "${BASH_SOURCE[0]}")/stack-up.sh"

# Removes the Compose project $1 with its volumes.
remove_stack() {
    log "Removing stack $1"
    docker compose -p "$1" down -v --remove-orphans
}

stop_stack() {
    check_worktree
    check_docker
    remove_stack "$(stack_name)"
}

# Prints "project<TAB>working dir" for each js-crm-* Compose project that has containers.
known_stacks() {
    docker ps -a --format '{{.Label "com.docker.compose.project"}}	{{.Label "com.docker.compose.project.working_dir"}}' |
        awk -F'\t' '$1 ~ /^js-crm-/ { print }' | sort -u
}

sweep_stacks() {
    check_docker
    local project dir removed=0 failed=0
    while IFS=$'\t' read -r project dir; do
        [ -n "$project" ] || continue
        if [ -n "$dir" ] && [ -d "$dir" ]; then
            echo "keeping $project: $dir exists"
            continue
        fi
        if remove_stack "$project"; then
            removed=$((removed + 1))
        else
            printf 'error: could not remove %s.\n' "$project" >&2
            failed=1
        fi
    done < <(known_stacks)
    echo "Swept $removed stack(s)."
    return "$failed"
}

run_check() {
    [ "${1:-}" = -- ] && shift
    [ "$#" -gt 0 ] || die "run needs a command: stack-down.sh run -- <command>"
    local status=0
    "$@" || status=$?
    # A subshell, so die's exit in the checks cannot skip the status handling.
    (stop_stack) || {
        [ "$status" -ne 0 ] || status=1
        printf 'error: could not stop the stack.\n' >&2
    }
    return "$status"
}

main() {
    case "${1:-}" in
        stop) stop_stack ;;
        run) shift && run_check "$@" ;;
        sweep) sweep_stacks ;;
        *) die "usage: stack-down.sh stop | run -- <command> | sweep" ;;
    esac
}

if [ "${BASH_SOURCE[0]}" = "$0" ]; then
    main "$@"
fi
