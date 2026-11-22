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

if [ ! -f .env ]; then
    log "Creating .env from .env.example"
    cp .env.example .env
fi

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

# PHPUnit renders Blade views that call @vite, which needs the build manifest.
if [ ! -f public/build/manifest.json ]; then
    log "Building frontend assets"
    npm run build
fi

# Gitignored placeholder that CI also creates. Tests use in-memory SQLite,
# so this is only needed when running the app against SQLite.
touch database/database.sqlite

log "Bootstrap complete. Run ./vendor/bin/phpunit to check the setup."
