#!/usr/bin/env bash
#
# Prepares a fresh checkout (git worktree or cloud sandbox) so that the test,
# lint and typecheck commands run on the host without Docker or Sail.
#
# Idempotent: every step is skipped when its output already exists, so it is
# safe to re-run. It never overwrites an existing .env.
#
# See docs/agents/environments.md.

set -euo pipefail

cd "$(dirname "$0")/.."

log() {
    printf '\n==> %s\n' "$*"
}

for cmd in php composer node npm; do
    if ! command -v "$cmd" >/dev/null 2>&1; then
        echo "error: '$cmd' is required but was not found on PATH" >&2
        exit 1
    fi
done

# Coverage needs a driver: pcov (recommended) or Xdebug. The module list is read
# into a variable first: grep -q can exit before php has written all of it, and
# under pipefail that broken pipe fails the check at random.
modules=$(php -m)
if ! grep -qix -e pcov -e xdebug <<<"$modules"; then
    echo "error: no PHP coverage driver is loaded, so coverage cannot be collected." >&2
    echo "fix: install pcov (recommended), e.g. 'pecl install pcov' or 'brew install shivammathur/extensions/pcov@8.4', then re-run scripts/bootstrap.sh." >&2
    exit 1
fi

if [ ! -f .env ]; then
    log "Creating .env from .env.example"
    cp .env.example .env
fi

# The browser passes reach Chrome through Sail's Selenium container (port 4444), never a
# host ChromeDriver. Add the three Dusk settings when .env lacks them; stack-up.sh moves the
# port in DUSK_APP_URL when it starts the stack.
for key in LARAVEL_SAIL DUSK_DRIVER_URL DUSK_APP_URL; do
    if ! grep -q "^$key=" .env; then
        case $key in
            LARAVEL_SAIL) value=1 ;;
            DUSK_DRIVER_URL) value=http://localhost:4444 ;;
            *) value=http://host.docker.internal:8000 ;;
        esac
        printf '%s=%s\n' "$key" "$value" >>.env
    fi
done

if [ ! -f vendor/autoload.php ]; then
    log "Installing PHP dependencies"
    composer install --no-interaction --prefer-dist --no-progress
fi

# Runs after composer install because artisan needs vendor/ to boot.
if ! grep -q '^APP_KEY=base64:' .env; then
    log "Generating APP_KEY"
    php artisan key:generate --no-interaction
fi

if [ ! -d node_modules ]; then
    log "Installing Node dependencies"
    npm ci --no-audit --no-fund
fi

# `npm ci` runs husky through the "prepare" script, which creates .husky/_ and
# points core.hooksPath at it. That script swallows its own failures, so check
# the result here instead of letting commits silently skip the pre-commit hook.
if [ ! -d .husky/_ ]; then
    echo "error: the git hook folder .husky/_ is missing, so commits here would skip the pre-commit hook." >&2
    echo "fix: run 'npx husky' in this checkout, then re-run scripts/bootstrap.sh." >&2
    exit 1
fi

# PHPUnit renders Blade views that call @vite, which needs the build manifest.
if [ ! -f public/build/manifest.json ]; then
    log "Building frontend assets"
    npm run build
fi

# The UI/UX reviewer drives a browser through @playwright/mcp, pinned in package.json, on the
# Chromium that matches it (about 590 MB with the headless shell, kept in Playwright's cache).
# The install is a no-op once that exact build is there. To refresh, see docs/agents/environments.md.
log "Installing the reviewer's Chromium"
playwright_cli=$(node -p "require('path').join(require('path').dirname(require.resolve('playwright-core/package.json', {paths: [require.resolve('@playwright/mcp/package.json')]})), 'cli.js')")
node "$playwright_cli" install chromium chromium-headless-shell

# Gitignored placeholder that CI also creates. Tests use in-memory SQLite,
# so this is only needed when running the app against SQLite.
touch database/database.sqlite

log "Bootstrap complete. Run ./vendor/bin/phpunit to check the setup."
