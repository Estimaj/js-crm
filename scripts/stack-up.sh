#!/usr/bin/env bash
#
# Starts this worktree's own app stack (Sail: app and MySQL) on ports nothing
# else on the host is using, with its database migrated and seeded with the
# testing login only, so the app starts empty.
#
# Before it starts anything it checks that:
#   - APP_ENV in .env is local or testing,
#   - Docker is running,
#   - the GitHub CLI is at least MIN_GH_VERSION (the stacked runner needs it),
#   - npm is installed and node_modules is present (scripts/bootstrap.sh).
#
# It then builds the frontend from this worktree's sources (npm run build). The
# app serves public/build through @vite and nothing else rebuilds it, so without
# this step a stack would show assets from whenever bootstrap last ran.
#
# Free ports are picked from what is actually listening (lsof), skipping ports
# already set in .env. The chosen APP_PORT, VITE_PORT and FORWARD_DB_PORT are
# written to .env, with APP_URL and COMPOSE_PROJECT_NAME. The stack is named
# js-crm-<worktree folder>, so a stop step can find it with
# `docker compose -p <name>`. Only this worktree's .env and its own compose
# project are touched.
#
# Usage: scripts/stack-up.sh [preflight | demo-data | verify-login]
#
# With "verify-login" it checks the stack that is running: the login page must
# render its form and every built asset it references must answer 200. It stops
# with a message naming the first asset that does not. The runner calls it once
# the stack is up and treats a failure like a failed preflight.
#
# With "preflight" it runs the checks above and stops, so a caller can learn
# whether a start would be refused without starting anything.
#
# With "demo-data" it resets the database of the stack that is already running
# to the testing login only, loads the demo data and starts nothing else. The
# browser check runs the empty state first, then this, then the populated state,
# so nothing the empty state saved is left in the demo state.
#
# See docs/agents/environments.md.

set -euo pipefail

MIN_GH_VERSION=2.40.0

ROOT=${STACK_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}
ENV_FILE=$ROOT/.env

log() { printf '\n==> %s\n' "$*"; }

die() {
    printf 'error: %s\n' "$*" >&2
    exit 1
}

# Prints the value of KEY in .env (last assignment wins), without quotes.
env_get() {
    [ -f "$ENV_FILE" ] || return 0
    awk -F= -v k="$1" '$1 == k { v = substr($0, length(k) + 2) } END { gsub(/^["\x27]|["\x27]$/, "", v); print v }' "$ENV_FILE"
}

# Sets KEY=VALUE in .env, replacing the line when it exists.
env_set() {
    local key=$1 value=$2 tmp
    tmp=$(mktemp)
    awk -F= -v k="$key" -v v="$value" '
        $1 == k { print k "=" v; done = 1; next }
        { print }
        END { if (!done) print k "=" v }
    ' "$ENV_FILE" >"$tmp"
    cat "$tmp" >"$ENV_FILE"
    rm -f "$tmp"
}

check_worktree() {
    # In a linked worktree .git is a file; in the primary checkout it is a folder.
    if [ -d "$ROOT/.git" ]; then
        die "$ROOT is the primary checkout. Run this in a git worktree."
    fi
    command -v lsof >/dev/null 2>&1 || die "lsof is required to find free ports."
}

check_env() {
    [ -f "$ENV_FILE" ] || die ".env not found in $ROOT. Run scripts/bootstrap.sh first."
    local app_env
    app_env=$(env_get APP_ENV)
    case "$app_env" in
        local | testing) ;;
        *) die "APP_ENV is '${app_env:-unset}'. The stack starts only for local or testing." ;;
    esac
}

check_docker() {
    command -v docker >/dev/null 2>&1 || die "Docker is not installed. Install Docker and start it."
    docker info >/dev/null 2>&1 || die "Docker is not running. Start Docker, then run this again."
}

check_gh() {
    command -v gh >/dev/null 2>&1 || die "The GitHub CLI (gh) is not installed. Version $MIN_GH_VERSION or newer is required."
    local version
    version=$(gh --version 2>/dev/null | sed -n 's/^gh version \([0-9][0-9.]*\).*/\1/p' | head -n 1)
    [ -n "$version" ] || die "Could not read the GitHub CLI version from 'gh --version'."
    if [ "$(printf '%s\n%s\n' "$MIN_GH_VERSION" "$version" | sort -V | head -n 1)" != "$MIN_GH_VERSION" ]; then
        die "The GitHub CLI is $version. Version $MIN_GH_VERSION or newer is required."
    fi
}

check_frontend() {
    command -v npm >/dev/null 2>&1 || die "npm is not installed. Install Node 22 and npm, then run this again."
    [ -d "$ROOT/node_modules" ] || die "node_modules not found in $ROOT. Run scripts/bootstrap.sh first."
}

# Prints the TCP ports something is listening on, one per line.
listening_ports() {
    # lsof exits 1 when nothing is listening; that is not an error here.
    { lsof -nP -iTCP -sTCP:LISTEN -Fn 2>/dev/null || true; } | sed -n 's/^n.*:\([0-9][0-9]*\)$/\1/p' | sort -un
}

# Prints the first port from $1 upward that is neither listening nor in the
# skip list ($2..., space separated).
free_port() {
    local port=$1 busy=$2 skip=$3
    while :; do
        case " $busy $skip " in
            *" $port "*) port=$((port + 1)) ;;
            *) break ;;
        esac
        [ "$port" -le 65535 ] || die "No free port found from $1 upward."
    done
    echo "$port"
}

choose_ports() {
    local busy skip app vite db dusk
    busy=$(listening_ports | tr '\n' ' ')
    skip=$(for k in APP_PORT VITE_PORT FORWARD_DB_PORT; do env_get "$k"; done | tr '\n' ' ')

    app=$(free_port 8000 "$busy" "$skip")
    vite=$(free_port 5173 "$busy" "$skip $app")
    db=$(free_port 3306 "$busy" "$skip $app $vite")

    env_set APP_PORT "$app"
    env_set VITE_PORT "$vite"
    env_set FORWARD_DB_PORT "$db"
    env_set APP_URL "http://localhost:$app"

    # A browser in a container reaches the app through the host's published
    # port, so an address set for it moves with the port chosen here.
    dusk=$(env_get DUSK_APP_URL)
    if [[ "$dusk" =~ ^(https?://[^/:]+):[0-9]+$ ]]; then
        env_set DUSK_APP_URL "${BASH_REMATCH[1]}:$app"
    fi
}

stack_name() {
    local folder
    folder=$(basename "$ROOT" | tr 'A-Z' 'a-z' | tr -c 'a-z0-9\n_-' '-')
    echo "js-crm-$folder"
}

compose() {
    docker compose -p "$STACK_NAME" --project-directory "$ROOT" "$@"
}

# Builds the frontend assets the app serves (public/build) from this worktree's
# sources, so the stack shows the code at HEAD.
build_frontend() {
    log "Building the frontend in $ROOT"
    (cd "$ROOT" && npm run build) || die "The frontend build failed. Fix it, then run this again."
}

start_stack() {
    local port=$1 sleep_for=${STACK_RETRY_SLEEP:-2} try
    env_set COMPOSE_PROJECT_NAME "$STACK_NAME"
    # Sail's compose file needs these to build the image for the host user.
    [ -n "$(env_get WWWUSER)" ] || env_set WWWUSER "$(id -u)"
    [ -n "$(env_get WWWGROUP)" ] || env_set WWWGROUP "$(id -g)"

    log "Starting stack $STACK_NAME"
    compose up -d --build --wait

    log "Migrating and seeding the database"
    for try in 1 2 3 4 5 6 7 8 9 10; do
        if compose exec -T laravel.test php artisan migrate --seed --force; then
            break
        fi
        [ "$try" -lt 10 ] || die "The database did not accept migrations. See: docker compose -p $STACK_NAME logs"
        sleep "$sleep_for"
    done

    log "Waiting for the login page on port $port"
    for try in 1 2 3 4 5 6 7 8 9 10; do
        if curl -fsS -o /dev/null "http://localhost:$port/login"; then
            return 0
        fi
        sleep "$sleep_for"
    done
    die "The login page did not answer on http://localhost:$port/login"
}

# Every runner worktree reaches Chrome through Sail's Selenium container, never a host
# ChromeDriver. Writes the three Dusk settings that say so when .env lacks them, so a
# fresh worktree and one made before this existed behave the same. Existing values stay.
ensure_sail_dusk() {
    local app
    app=$(env_get APP_PORT)
    [ -n "$(env_get LARAVEL_SAIL)" ] || env_set LARAVEL_SAIL 1
    [ -n "$(env_get DUSK_DRIVER_URL)" ] || env_set DUSK_DRIVER_URL http://localhost:4444
    [ -n "$(env_get DUSK_APP_URL)" ] || env_set DUSK_APP_URL "http://host.docker.internal:${app:-8000}"
    return 0
}

# The Selenium container is started by hand. When it does not answer, say so as an
# environment fault: the browser passes would otherwise fail inside Dusk.
check_selenium() {
    local url
    [ "$(env_get LARAVEL_SAIL)" = 1 ] || return 0
    url=$(env_get DUSK_DRIVER_URL)
    [ -n "$url" ] || return 0
    curl -fsS -o /dev/null --max-time 5 "${url%/}/status" 2>/dev/null \
        || die "Environment fault: the Selenium container does not answer at $url. Start selenium/standalone-chrome on that port; the browser passes are skipped."
}

preflight() {
    check_worktree
    check_env
    ensure_sail_dusk
    check_selenium
    check_docker
    check_gh
    check_frontend
}

# Resets the database of the stack that is running to the testing login only, then
# loads the demo data (DemoSeeder). DemoSeeder does nothing when a client already
# exists, so without the reset a client saved before this would leave the demo
# state without its demo data.
load_demo_data() {
    log "Resetting the database of $STACK_NAME"
    compose exec -T laravel.test php artisan migrate:fresh --seed --force \
        || die "The database did not reset. See: docker compose -p $STACK_NAME logs"
    log "Loading the demo data into $STACK_NAME"
    compose exec -T laravel.test php artisan db:seed --class=DemoSeeder --force \
        || die "The demo data did not load. See: docker compose -p $STACK_NAME logs"
}

# Fails unless the login page renders its form and every built asset it
# references (/build/...) returns 200. A stack whose page loads but whose assets
# 404 shows a blank page to the browser, which wastes a review.
verify_login() {
    local url html assets asset code
    url=$(env_get APP_URL)
    [ -n "$url" ] || die "APP_URL is not set in $ENV_FILE."
    html=$(curl -fsS "$url/login") || die "The login page did not load at $url/login."
    case "$html" in
        # Inertia writes the component name JSON-escaped, so the slash is "\/".
        *data-page=*auth*login*) ;;
        *) die "The login page at $url/login did not render the login form." ;;
    esac
    assets=$(printf '%s\n' "$html" | grep -oE '(src|href)="[^"]*/build/[^"]*"' | sed -E 's/^(src|href)="//; s/"$//' | sort -u || true)
    [ -n "$assets" ] || die "The login page at $url/login references no built assets."
    while IFS= read -r asset; do
        case "$asset" in /*) asset=$url$asset ;; esac
        code=$(curl -sS -o /dev/null -w '%{http_code}' "$asset") || code=000
        [ "$code" = 200 ] || die "The login page needs $asset, which returned $code."
    done <<<"$assets"
}

main() {
    preflight
    [ "${1:-}" != preflight ] || return 0
    STACK_NAME=$(stack_name)
    if [ "${1:-}" = verify-login ]; then
        verify_login
        return 0
    fi
    if [ "${1:-}" = demo-data ]; then
        load_demo_data
        return 0
    fi
    [ -z "${1:-}" ] || die "unknown argument: $1 (usage: stack-up.sh [preflight | demo-data | verify-login])"
    choose_ports
    build_frontend
    start_stack "$(env_get APP_PORT)"
    log "Stack $STACK_NAME is up at $(env_get APP_URL)"
}

if [ "${BASH_SOURCE[0]}" = "$0" ]; then
    main "$@"
fi
