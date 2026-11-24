# Environments: git worktrees and cloud agents

There are two ways to run this repo:

- **Sail (Docker)** is the normal local setup, defined in `compose.yaml`.
- **Host only** runs PHP and Node directly, with no Docker. Git worktrees and cloud agent sandboxes use this mode. Tests use in-memory SQLite, so no database server is needed.

## Bootstrap a checkout

From the repo root:

```bash
scripts/bootstrap.sh
```

The script creates `.env` from `.env.example` and generates `APP_KEY`. It installs Composer and npm dependencies, builds the frontend, and creates `database/database.sqlite`. Each step is skipped when its output already exists, so re-running is safe. The script never overwrites `.env`.

Host prerequisites match CI: PHP 8.4 with PDO SQLite and a coverage driver, Composer 2, Node 22 and npm. The recommended driver is [pcov](https://github.com/krakjoe/pcov) (`pecl install pcov`). The bootstrap fails with an install hint when neither pcov nor Xdebug is loaded.

## Checks

These are the same commands the CI workflows run:

```bash
./vendor/bin/phpunit
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G --no-progress
npm run format:check
npm run lint
npm run typecheck
```

Coverage is collected with `./vendor/bin/phpunit --coverage-text`. CI runs that on every pull request and prints the report in the test job log.

After you move, rename or add classes, run `composer dump-autoload` before the tests. If the Structure tests fail and you changed no code, look for a stale fixture file in `tests/Structure/`, such as `trait-fixtures.neon`. One session lost six test runs to this.

## Git worktrees

A new worktree contains only tracked files. `.env`, `vendor/`, `node_modules/`, `public/build/` and `database/database.sqlite` are gitignored and are not copied, so run the bootstrap in each worktree.

- **Don't copy `.env` from the main checkout.** It holds local credentials. The bootstrap generates a fresh `APP_KEY` for each worktree, which is enough for tests.
- **Git hooks** are wired by husky. `core.hooksPath` is stored in the shared `.git/config`, so the first `npm ci` in any worktree sets it for all of them. Each worktree also needs its own `.husky/_`, which `npm ci` creates. Until then, git silently skips the hooks there. The bootstrap fails if `.husky/_` is missing and tells you to run `npx husky`. The pre-commit hook runs lint-staged: ESLint and Prettier on scripts, Pint on PHP, Prettier on Markdown. When covered code is staged without its doc, lint-staged also runs `scripts/docs-agent.php`: a headless `claude -p` run that can read the repo and edit only `docs/` (not `docs/adr/`), `GLOSSARY.md` and `CLAUDE.md`, with no shell. Its edits are staged into the same commit. A run over the timeout (300 s, set `DOCS_AGENT_TIMEOUT` to change it) or a failed run blocks the commit with a message; update the doc by hand and commit again.
- **Sail port clashes.** If two worktrees run Sail at the same time, set unused `APP_PORT`, `VITE_PORT` and `FORWARD_DB_PORT` values in each `.env`. The defaults are 80, 5173 and 3306.

### Checkout map

- **Your main checkout** (`js-crm`): your working copy. Keep it on a branch that is up to date with `origin/main`.
- **Feature worktrees** (`../js-crm-<topic>`): one per branch, created with `git worktree add`. Remove each one with `git worktree remove` when its PR merges.
- **`../js-crm-stack`:** the build worktree of a stacked run. The script creates it from `origin/main`.
- **`../js-crm-implement-stack`:** the state and logs of a stacked run, outside `.git`. The review can't write into `.git`, so the state lives here. Run the script from the same checkout each time, so it resumes.

## Cloud agent sandboxes

Use `scripts/bootstrap.sh` as the sandbox setup command, with the host prerequisites above installed in the image.

These work without Docker: the test, lint, typecheck and PHPStan commands above.

These don't work without Docker or extra setup:

- **Boost MCP.** The `laravel-boost` server in `.mcp.json` runs through Sail, which needs its Docker containers running. On a host-only sandbox it fails with "Sail is not running". Ignore it there.
- **Running the app.** The default `.env` points at a MySQL host that only exists inside Sail. To run the app in a sandbox, switch the connection to SQLite in `.env`, then migrate:

    ```bash
    php artisan migrate --force
    php artisan serve
    ```

    Set `DB_CONNECTION=sqlite` and `DB_DATABASE=database/database.sqlite` in `.env` first.

- **GitHub issues.** The issue-tracker skills in [issue-tracker.md](issue-tracker.md) use `gh`, so the sandbox needs GitHub access to `Estimaj/js-crm`.
