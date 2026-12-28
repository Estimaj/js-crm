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
./vendor/bin/paratest --testsuite Lint
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G --no-progress
npm run format:check
npm run lint
npm run typecheck
npm run test
```

The default `./vendor/bin/phpunit` run skips the Lint suite, the tests in `tests/Unit/Lint` for the shell scripts, the runner and the docs and structure checks. It takes about 4 minutes on a Mac with `./vendor/bin/phpunit --testsuite Lint`, so run it on purpose. `./vendor/bin/paratest --testsuite Lint` runs the same tests in parallel processes, one per CPU core by default (`brianium/paratest` is a dev dependency), and takes about 1.5 minutes on a 10-core Mac. CI runs that suite in its own job, `Lint tests` in the `tests` workflow, on every pull request, in parallel with the default `ci` job.

`npm run test` runs Vitest on plain Node by default. Component and hook tests opt into jsdom per file: they start with a `// @vitest-environment jsdom` comment. Every other test runs with no database, DOM or PHP. Run it on the host, with Node 22 or 24. In Sail it fails with "Cannot find native binding": Sail mounts the project, so the container gets the Mac's `node_modules`, and Vite's bundler (rolldown) needs the Linux build. Either run it on the host, or run `sail npm ci` once. That second option installs Linux binaries for the host too, so run `npm ci` on the host again before `npm run dev` or `npm run build`.

Coverage is collected with `./vendor/bin/phpunit --coverage-text`. Pull requests run the tests without it, to stay fast. For a report, start the `tests` workflow by hand with `coverage` ticked (Actions, tests, Run workflow), or run `gh workflow run tests.yml -f coverage=true`. The report goes to the run's summary page.

After you move, rename or add classes, run `composer dump-autoload` before the tests. If the Structure tests fail and you changed no code, look for a stale fixture file in `tests/Structure/`, such as `trait-fixtures.neon`. One session lost six test runs to this.

## Browser tests (Dusk)

Browser tests live in `tests/Browser` and run on [Laravel Dusk](https://laravel.com/docs/dusk) in their own `Browser` PHPUnit suite. The default `./vendor/bin/phpunit` run sets `defaultTestSuite="Unit,Feature"`, so it and CI never need Chrome or ChromeDriver. Run the browser suite on purpose:

```bash
./vendor/bin/phpunit --testsuite Browser
```

Most of its tests sign in with the testing login, create the records they need, work a screen through the browser (the Appointment dialog, the Agenda on a phone, the searchable selects, the Service and category pages, the period picker) and remove what they created. Two take screenshots: `SignInScreenshotsTest`, of the sign-in page (`/login`) at desktop 1280 by 800 and phone 390 by 844, and `PageScreenshotsTest`, of a plan of pages, described below. The sizes are the window's, so the page itself is a little shorter.

The whole suite needs four things, and the commands under "Chrome in a container" set them all:

- **The app and the tests on one database.** The tests create records directly and the app has to see them. `phpunit.xml` gives the tests in-memory SQLite unless the shell says otherwise, and `.env` does not change that, so set `DB_CONNECTION` and `DB_DATABASE` in the shell that runs the tests.
- **The testing login**, which `php artisan migrate --seed` creates.
- **`DUSK_SCREENSHOT_STATE` and a `plan.json`** for `PageScreenshotsTest`, which fails without them. Leave it out with `--exclude-filter PageScreenshotsTest`.
- **No Clients** for `test_the_empty_client_list_fills_a_new_client_from_the_search`, which is skipped when there are any. A fresh database has none.

Three things to know when writing a test:

- Each test gets a new browser, signed out. `DuskTestCase` closes it after each test.
- Dusk takes CSS selectors only. `DuskTestCase` adds XPath: a selector that starts with `//` works in `click()`, `waitFor()`, `assertSeeIn()` and the rest.
- Dusk's `clear()` empties a field without a keystroke, which React does not see. `type()` after it is fine. To leave a field empty, send keys: `->keys('#price', ['{control}', 'a'], '{backspace}')`.

**Screenshot a plan of pages.** `PageScreenshotsTest` reads `plan.json` from `$DUSK_ARTIFACTS_DIR`, signs in with the testing login that `stack-up.sh` creates, and screenshots each listed page at both widths. The runner runs it twice, with `DUSK_SCREENSHOT_STATE` set to `empty` (a fresh database) and to `demo` (after `stack-up.sh demo-data`), and the images are named `<state>-<page>-<width>.png`. Reviewers never run it:

```json
{
    "pages": [
        { "page": "obligations", "path": "/obligations", "reason": "changed" },
        { "page": "clients/history", "path": "/clients/1", "reason": "changed" }
    ]
}
```

`page` labels the images and `path` is the URL path on the running app. Each page gets `<page>-desktop.png` and `<page>-phone.png` (slashes become dashes, so `clients-history-desktop.png`). A plan lists pages only: an entry with `steps` or `states` is rejected with a message saying that a plan lists pages only. Every page runs at both widths in both states. A missing or malformed plan fails the test with a message that says what is wrong. The app must have the testing login, or the sign-in fails: `stack-up.sh` creates it.

**Where files go.** Screenshots, console logs and page sources are written outside the repository, to `$DUSK_ARTIFACTS_DIR/{screenshots,console,source}`. Without `DUSK_ARTIFACTS_DIR` the folder is `js-crm-dusk` in the system temp directory. The runner sets it to its state folder, `.runner/`. The sign-in files are `sign-in-desktop.png` and `sign-in-phone.png`.

**Host setup.** The host needs Google Chrome and a ChromeDriver that matches its major version:

```bash
php artisan dusk:chrome-driver --detect
```

This downloads the matching driver into `vendor/laravel/dusk/bin/`. Set it up again after every Chrome update: a driver from an older Chrome fails with "session not created: This version of ChromeDriver only supports Chrome version N". `vendor/` is gitignored, so each worktree needs its own download.

**The app must already be running** at `APP_URL`, for example `php artisan serve` with `APP_URL=http://127.0.0.1:8000`. Dusk starts ChromeDriver itself, but not the app. Set `DUSK_DRIVER_URL` to use a ChromeDriver you started yourself, and `DUSK_HEADLESS_DISABLED=1` to watch the browser.

**Chrome in a container.** To keep Chrome off the host, run `selenium/standalone-chrome` on the same Docker network as the app, and run the tests in the app's container. From a worktree, with its own SQLite database and no Sail stack:

```bash
docker network create browser-suite
docker run -d --name browser-suite-chrome --network browser-suite --network-alias chrome --shm-size=2g selenium/standalone-chrome
docker run -d --name browser-suite-app --network browser-suite --network-alias laravel.test \
    -v "$PWD":/var/www/html -w /var/www/html \
    -e LARAVEL_SAIL=1 -e APP_URL=http://laravel.test -e DUSK_APP_URL=http://laravel.test -e DUSK_DRIVER_URL=http://chrome:4444 \
    -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/app.sqlite -e DUSK_ARTIFACTS_DIR=/tmp/dusk -e DUSK_SCREENSHOT_STATE=empty \
    --entrypoint sh sail-8.4/app -c 'touch /tmp/app.sqlite && php artisan migrate --seed --force && exec php artisan serve --no-reload --host=0.0.0.0 --port=80'
docker exec browser-suite-app sh -c 'mkdir -p /tmp/dusk && echo "{\"pages\":[{\"page\":\"services\",\"path\":\"/services\",\"reason\":\"suite run\"}]}" > /tmp/dusk/plan.json'
docker exec browser-suite-app ./vendor/bin/phpunit --testsuite Browser
```

`sail-8.4/app` is the image Sail builds. The suite takes about 2 minutes. `docker cp browser-suite-app:/tmp/dusk "$TMPDIR"` copies the screenshots out of the container, and not into the repository. Remove it all with `docker rm -f browser-suite-app browser-suite-chrome && docker network rm browser-suite`.

With a Sail stack running, use its app and MySQL instead: join the Chrome container to the stack's network with `docker network connect --alias chrome <project>_sail <chrome container>`, then run the last two commands through `docker compose exec` in `laravel.test`, with the same `DUSK_*` settings and `DB_CONNECTION=mysql -e DB_DATABASE=js_crm`.

`LARAVEL_SAIL=1` stops Dusk from starting a host ChromeDriver. `DUSK_APP_URL` is the address the browser opens. Do not name the app's container `app`: Chrome forces HTTPS on every `.app` address.

**Do not reach the app through `host.docker.internal` for the whole suite.** Docker Desktop's proxy between a container and the host now and then drops a new connection, and the browser waits about 68 seconds for it. In a test that shows as a sign-in that times out after 15 seconds, or a page that takes a minute to load, while the app is idle. It happened about once in every few hundred connections, and `php artisan serve` opens one for each file. A longer timeout only hides it. Between two containers on one network there were no drops in 21,000 connections.

**Where a runner worktree gets these settings.** Every runner worktree runs the baseline passes through Sail, with no host ChromeDriver. `scripts/bootstrap.sh` appends `LARAVEL_SAIL=1`, `DUSK_DRIVER_URL=http://localhost:4444` and `DUSK_APP_URL=http://host.docker.internal:8000` to the new `.env` when a line is missing, and `stack-up.sh` (its preflight, so a worktree bootstrapped earlier gets them too) fills in any that are still missing. Values already in `.env` are kept. The Selenium container is still started by hand. These passes do go through `host.docker.internal`, so the dropped connections described above can fail a sign-in there. `stack-up.sh` moves the port in `DUSK_APP_URL` with `APP_PORT` whenever it starts the stack. The preflight then asks `<DUSK_DRIVER_URL>/status` for an answer. When there is none it fails with `Environment fault: the Selenium container does not answer at <url>`, which the runner puts in the browser-check line (`skipped, preflight failed: ...`). The baseline passes are skipped and the implementer is not sent back.

## Start a worktree's own stack

```bash
bash scripts/stack-up.sh
```

This starts the worktree's Sail stack (app and MySQL) on ports nothing else on the host is using, then migrates its database and creates the testing login only, so the app starts empty, and waits for `/login` to answer. `bash scripts/stack-up.sh demo-data` resets the database of the stack that is running to the testing login only (`migrate:fresh --seed`), then loads the demo data (`DemoSeeder`). It stops with a message when `APP_ENV` in `.env` is not `local` or `testing`, when Docker is not running, or when the GitHub CLI is older than `MIN_GH_VERSION` (set at the top of the script).

Ports come from what is listening (`lsof`), counting up from 8000 (`APP_PORT`), 5173 (`VITE_PORT`) and 3306 (`FORWARD_DB_PORT`). Ports already set in `.env` are skipped. The chosen ports, `APP_URL` and `COMPOSE_PROJECT_NAME` are written to this worktree's `.env`. The stack is the Compose project `js-crm-<worktree folder>`, so `docker compose -p js-crm-<folder> down` finds it. The stacked runner builds in `.claude/worktrees/runner`, so its stack is `js-crm-runner`: do not give another checkout a folder named `runner`, or the two share one set of containers and one database volume (ADR 0009). Run `scripts/bootstrap.sh` first. Only this worktree's `.env` and Compose project are touched.

`bash scripts/stack-up.sh preflight` runs the three checks and starts nothing.

**The asset check.** `bash scripts/stack-up.sh verify-login` checks the stack that is running. The login page must render its form, and every built asset it references under `/build/` must return 200. It stops with a message naming the first asset that does not, for example `The login page needs http://localhost:8000/build/assets/app.js, which returned 404.` The runner calls it right after the stack starts and treats a failure as a failed preflight: it stops the stack, skips the browser test, states the reason in the round's browser-check line (which the round's index comment keeps) and lets the UI/UX reviewer continue read-only. A failed check never sends the implementer back for a retry, because only failed CI, important findings and requested changes do.

**Reviewer post entries.** Every reviewer is allowed the post command, `scripts/post-review-comment.sh`, listed in `scripts/reviewers.json`. The runner also allows the same script by its absolute path in the worktree, `Bash(<worktree>/scripts/post-review-comment.sh:*)`, so a reviewer that changed directory can still post. That entry names the post script only and allows no other command. The reviewer prompts also tell reviewers never to change directory.

**The `review:` commands and their wrapper.** So the UI/UX reviewer can set up the data a changed screen needs without raw SQL or a tinker session, the app has three console commands in `app/Console/Review`. They register only when `APP_ENV` is `local` or `testing`, each one also refuses to run anywhere else (it prints why and writes nothing), and they add no schema:

- `php artisan review:create <Model> [key=value ...]` makes one record of a model in `App\Models` from its factory, with the given attributes, and prints its id and attributes. A whole number up to 15 digits, `true`, `false` and `null` are read as such; anything else (`1e3`, a longer number) stays text. Hidden fields such as password hashes are not printed. An unknown model, a model without a factory, a column the table does not have, or attributes the factory or database rejects fail with a message and write nothing (the create runs in a transaction).
- `php artisan review:find <Model> [field=value ...] [--limit=20]` prints the matching records (archived ones included) and changes nothing. A condition is `field=value`, or `field!=value`, `field>value`, `field<value`, `field>=value`, `field<=value`. `null` as the value tests for null.
- `php artisan review:reset <empty|demo>` rebuilds the database as `migrate:fresh --seed` does, which leaves the testing login only, and for `demo` then loads `DemoSeeder`.

`scripts/review-artisan.sh review:<command> [arguments...]` is the only way the reviewer runs them. It runs `php artisan` inside the ticket's own stack container (`docker compose -p js-crm-<folder> exec`) and refuses, with a message that says why, a command outside the `review:` family, `--env` and `--database` options, a `REVIEW_STACK` that is not this worktree's own stack name (or is unset), and an `APP_ENV` in `.env` that is not `local` or `testing`. `REVIEW_LOG_DIR`, the round's folder, must be set: every call, refused or run, is appended to `review-artisan.log` there as one tab-separated line with the time, the outcome (`refused` or `exit <status>`), the arguments and the result. The UI/UX reviewer gets the wrapper when the app is running: `scripts/reviewers.json` allows `Bash(scripts/review-artisan.sh:*)` (the runner adds the same script by its absolute path in the worktree), and the runner sets `REVIEW_STACK` to the worktree's stack name and `REVIEW_LOG_DIR` to the round's folder. Without the app the reviewer gets neither.

**Models and effort.** `scripts/reviewers.json` names the model and effort of every session. Its `models` object holds the tiers (`standard`, `strongest`, `light` and `planning`), each with a `model` and an `effort` (low, medium, high, xhigh or max). An effort left out passes no flag, so the CLI default applies. Each reviewer runs on one tier. The `implement` entry names the model and effort of the implement sessions. `--model` and `--effort` on `scripts/implement-stack.sh` override that entry for one run, and `load_reviewers` refuses a file with an unknown effort level or a missing entry.

**The UI/UX reviewer's browser.** The reviewer works the running app through a real browser, on the `light` tier of `scripts/reviewers.json`, which sets its model and effort. Its session runs with `--strict-mcp-config` and an MCP configuration the runner writes to the round's folder (`uiux-mcp.json`), so the only tools besides the built-in ones are the browser server's: no project tool server, plugin or connector is loaded. The browser server is `@playwright/mcp`, pinned to an exact version in `package.json` and started with `--headless --isolated`, so nothing is saved to a profile on disk, and with no `--browser` option, so it uses the pinned Chromium that Playwright downloaded and never the host's Chrome. `--allowed-origins` limits it to the ticket's own stack, the scheme, host and port of `APP_URL` in the worktree's `.env`; that limit is best-effort, not a security boundary (the server says it does not affect redirects). `--output-dir` is the round's `screenshots` folder, outside the worktree.

The reviewer signs in through the UI with the testing login (`test@example.com`, password `password`), creates records through the UI first, exercises the changed behaviour through the UI, and uses the wrapper only for setup records and for states the UI cannot reasonably reach. For each behaviour it changed it saves `<name>-desktop.png` (1280 by 800) and `<name>-phone.png` (390 by 844) into the screenshots folder, the suffixes `post-review-comment.sh` attaches unchanged. Its allow-list holds exactly these browser tools: `browser_navigate`, `browser_navigate_back`, `browser_snapshot`, `browser_click`, `browser_type`, `browser_fill_form`, `browser_select_option`, `browser_press_key`, `browser_hover`, `browser_resize`, `browser_take_screenshot`, `browser_wait_for`, `browser_console_messages`, `browser_network_requests`, `browser_tabs`, `browser_handle_dialog`, `browser_find` and `browser_close`. Run code, evaluate, file upload and drop are not allowed. Besides those it may run the post script and the wrapper (each by relative and absolute path), and Claude's own `Write` and `Edit` tools may write only its comment file and the round's `screenshots` folder, so the wrapper's audit log and the runner's state files stay out of reach. The browser server writes files itself, and Claude's allow entries do not govern those writes: a `filename` given to a screenshot, snapshot, console or network tool may land in `--output-dir` or in the server's workspace root, which is the worktree. So the runner checks the worktree when the reviewer ends: any changed or untracked (not gitignored) file is removed, the tree is reset to the commit it had before the review, and the browser-check line says the reviewer changed the branch. Its session is in the default permission mode, so a headless run denies whatever no entry allows. A round with no running app gets an empty MCP configuration, no browser tools and no wrapper.

**Caps, retry and fallback of the UI/UX session.** The session runs with a spend cap (`--max-budget-usd`) and a wall-clock limit, both kept in the `uiux` entry of `scripts/reviewers.json` as `maxBudgetUsd` (starting value 3) and `timeLimitMinutes` (starting value 20), so they can be tuned without a code change. The host has no `timeout` command, so a watchdog in the runner stops a session that outlives the limit (it kills the session and everything it started) and notes that in the session's log. The log is the session's transcript (`stream-json`): `uiux.log` for the first run and `uiux-retry.log` for the second.

- A session that posts no valid comment (it hit a cap, crashed, was stopped by the watchdog or was denied its post) is run once more on the `standard` tier of `scripts/reviewers.json`, with the same caps, tools and prompt. A posted `unverified` verdict never triggers the retry, since a comment was posted.
- When the second run also posts nothing, the round's UI/UX status is `unverified`: its row in the round's index says so and links the transcript of the second run, and the ticket stacks with the `needs-human-check` label and the comment that names what to check, like any other `unverified` check.
- When the browser server is not installed (`node_modules/@playwright/mcp/cli.js` is missing), the reviewer gets no browser tools and no wrapper, and its prompt tells it to fall back to the read-only check from the baseline images and the code. It is also told to do the same when the browser tools fail to start in the session. The comment says why there was no live check and carries `Verdict: unverified` with a `### What I tried` section. The round does not fail.

**Install and refresh the browser.** `scripts/bootstrap.sh` installs the pinned package with `npm ci` and then its Chromium (about 590 MB with the headless shell, kept in Playwright's cache outside the repository), once per host, like the Dusk driver:

```bash
node node_modules/playwright-core/cli.js install chromium chromium-headless-shell
```

To move to a newer browser server, run `npm install --save-dev --save-exact @playwright/mcp@<version>`, commit `package.json` and `package-lock.json`, and run the command above again: the Chromium build follows the package version, so an old build is not reused.

**What the UI/UX comment shows.** Every UI/UX comment has a `### Records created` section: one entry for each record the reviewer created or edited, saying what it is, whether it came from the UI or the database, the exact command or UI steps, and a flag when the UI could not have produced it. It reads "Nothing." when the reviewer created nothing. A UI/UX `unverified` verdict also needs a `### What I tried` section covering the reviewer's UI and database attempts. `post-review-comment.sh` refuses a UI/UX comment without the first, and an `unverified` one without the second. Missing data is never accepted as the reason for `unverified`, because creating data is the reviewer's own job. The other reviewers' rules are unchanged.

**The UI/UX check in the stacked runner.** A ticket that changes no file under `resources/`, `routes/` or `app/Http/Controllers/` runs no UI/UX check. For any other ticket a planning session starts alongside the other reviewers. It has no browser and posts nothing, and it writes `plan.json`, the pages the change affects, as a list of pages (a label, a URL path and a reason) with no steps or states. It runs on its own model entry, `uiux-plan` in `scripts/reviewers.json`, on the `planning` tier, apart from the `uiux` reviewer's. The runner runs `stack-up.sh preflight` before the round starts and states a failure in the round's start comment, which also says the browser check is skipped. As soon as the plan is written, with a passing preflight, the runner runs the browser test on every planned page twice. It does not wait for CI or for the code review, which run beside it; CI is only read when the round is decided, so a red CI still fails the round after the UI/UX comment is posted. The first pass starts from `stack-down.sh stop`, which removes the volumes, so it sees an empty database. The second pass runs after `stack-up.sh demo-data`, which resets the database first, so nothing the first pass saved is left. After the second pass the stack stays up in the demo state while the UI/UX reviewer runs, and the runner stops it when the reviewer ends, whether the reviewer passed, failed or hit a cap. A stack that fails to stop is reported in the round's browser-check line. If the demo data did not load, the runner stops the stack before the review, so the reviewer never gets an app that is not in the demo state. After a failed preflight or start, or without a plan, the review runs without screenshots and its comment says why, so every round with UI files gets a UI/UX comment (except a skipped later round, see the next paragraph). The review session reads the screenshots of both states, works the app through its browser (see above) and posts the comment. `post-review-comment.sh` attaches each planned page's `*-desktop.png` and `*-phone.png` from the round's `screenshots` folder to the comment with `gh pr comment --attach`, so both states show inline. An image over 10 MB is not attached and the comment names it. Nothing is committed and the pull request body is never edited. Afterwards the runner resets the worktree to the commit it had before the review started. Only the UI/UX reviewer may give the verdict `unverified`, when the screenshots do not show a changed screen or dialog; `post-review-comment.sh` refuses it from the others. The ticket still stacks, and the runner adds the `needs-human-check` label to the pull request with a comment that says what to check. A `human decision` verdict fails the ticket at once.

**Later rounds do less UI/UX work.** Round one is as described above. Every round also saves the commit it reviewed in a `head` file in its folder.

- _The recipe._ Before it posts, the UI/UX reviewer writes `uiux-recipe.md` in the round's folder. The prompt says what it holds: for each state or behaviour the reviewer looked at (the empty and demo states and each thing it exercised), the page path, the exact UI steps, and the exact `scripts/review-artisan.sh` commands in order, plus the findings it left open and where to look. A missing recipe never fails a round.
- _The handover._ In rounds two to four, when the reviewer runs, its prompt names the last UI/UX comment and recipe (those of the latest earlier round whose reviewer posted a comment) and the files changed since that round's commit. It asks the reviewer to re-check only what those commits touched plus its earlier findings, and to follow the recipe rather than rediscover the way. The planning session and the browser passes run as before.
- _The skip._ From round two on, when the commits since that source round touch nothing under `resources/`, `routes/` or `app/Http/Controllers/` (the paths that decide whether a ticket has UI files), the runner starts no planning session, no browser passes and no UI/UX reviewer. It reuses the source round's verdict, and the round's index says so: the browser-check line reads `skipped, no UI path changed since round <n>, so its UI/UX verdict is reused`, and the UI/UX row keeps the earlier verdict and a link to the earlier comment, marked as reused. A skipped round posts no new UI/UX comment. The runner reuses only a `pass` or `unverified` verdict. After a `changes` verdict, or when the earlier commit is unknown, the reviewer runs normally. An `unverified` verdict that is reused still labels the pull request when the ticket passes.

**Replay a UI/UX round without posting.** `scripts/implement-stack.sh --uiux-dry-run <issue>` runs the UI/UX round of one ticket on its existing branch. The option takes the issue's number, not the pull request's. To re-review a merged or open pull request without adding comments to it, pass the number of the issue it closes. Pull request #270 is the one for issue #253, so it is replayed with 253:

```bash
scripts/implement-stack.sh --uiux-dry-run 253
```

The branch is the one the runner names for the ticket (`feat/issue-<n>-<slug>`), local or on origin. A pull request is not needed: when one exists (open or closed) its base is the parent branch, otherwise `--base` is (default `main`). The run does the same as a normal round: preflight, the planning session, both browser passes, the stack left up for the reviewer and stopped after it. CI is taken as green. A ticket with no UI files prints that and runs nothing. Nothing reaches GitHub: the runner only reads (`gh issue view`, `gh pr list`), and the post script, given `REVIEW_DRY_RUN_DIR`, still checks the comment but writes it instead of posting. The result is in the state folder (`.runner/`), `issue-<n>/round-dry-<time>/dry-run/`: `comment.md`, the body the post script would have sent (with its over-10 MB note when it applies), and `attachments/`, every image it would have attached. The ticket is not marked stacked or failed, no label is added, and the queue and a normal run's state are untouched. The replay takes the run lock like a real run, because it uses the same build worktree and Docker stack, so it refuses to start while another run holds the lock. The round's start comment is never created, so no comment is edited either. The reviewer is given no real repository or pull request number (`dry-run` and `0`), so a branch cut before this mode existed, whose own post script ignores the dry run, still cannot post. A replay runs that branch's own `stack-up.sh`, `stack-down.sh` and Dusk test, as a normal round on it does.

`--worktree <path>` picks the worktree for the replay (the default is `.claude/worktrees/runner`). A `WORKTREE` environment variable is ignored, because the script resets it at startup. A branch cut before the reviewer existed has no `review-artisan.sh`, no `review:` commands and no `@playwright/mcp`. To replay one, merge `main` into a local copy of the branch first, as the #283 replay did.

**Retries and follow-ups.** A retry goes back to the implementer only when there is something to fix: red CI, an important code review finding or a reviewer that asked for changes. When a reviewer only failed to post, the next round reviews the same code again without a new attempt. A retry that was asked for a fix and made no commit fails the ticket. The Standards reviewer lists terms the change uses that `GLOSSARY.md` does not define, and entries the change makes incomplete or wrong, in a `### Glossary` section instead of asking for changes, and when the ticket stacks the runner posts that list on the parent spec (or the ticket, when it has none) as a follow-up for the domain-modeling skill.

**Waiting for CI.** The round waits for CI only after the code review and the other reviewers have started, and the UI/UX check does not wait for it at all. The runner asks GitHub for the pull request's checks every 30 seconds and does not use `gh pr checks --watch`, which never returns when GitHub keeps reporting a finished job as in progress (a `Docs staleness` job did this on pull request 285, and the run waited 50 minutes). CI normally takes about 2 minutes. When the checks are still pending 10 minutes after the runner first saw them pending, the ticket fails the way any other failed ticket does: the `failed` label, a `failed` row in the state file, and a comment on the issue that names the pull request, says CI was still pending after 10 minutes and lists the pending checks. The reviewers of that round finish first, and the stack stops there. Re-run the stuck job on the pull request, then run the script again: it resumes the ticket from its branch. `--ci-timeout <seconds>` changes the limit (default 600).

## Stop a worktree's stack

```bash
bash scripts/stack-down.sh stop              # remove this worktree's stack and its volumes
bash scripts/stack-down.sh run -- <command>  # run a check, then stop the stack
bash scripts/stack-down.sh sweep             # remove stacks whose worktree folder is gone
```

`stop` runs `docker compose -p js-crm-<folder> down -v --remove-orphans`. Other stacks and the primary checkout are not touched; it refuses to run in the primary checkout.

`run` is how the runner wraps a check: the stack is stopped whether the command passed or failed, and the script exits with the command's status. If the command passed but the stop failed, it exits 1.

`sweep` lists the `js-crm-*` Compose projects on the host and removes each one whose recorded working directory no longer exists. Stacks whose worktree still exists are kept.

## If the old-layout guard stops a run

Before [ADR 0009](../adr/0009-runner-state-lives-in-the-repo.md) the runner kept its state in a folder next to the main checkout and built in a worktree next to it. A real run, `--uiux-dry-run` and `runner-start` refuse to start while leftovers of that layout remain, because the runner would otherwise ignore them without a word. The guard stops on:

- a sibling folder of this repository whose name ends in `-implement-stack` and whose `state.tsv` has rows (another repository's folder is left alone), and
- a build worktree whose name ends in `-stack` and that sits outside `.claude/worktrees/`.

The message names each one and ends with the stop line:

```text
error: old runner state in <folder> (<n> rows), which the runner no longer reads. Its state is now in <main checkout>/.runner.
error: old runner build worktree at <path>. The runner now builds in <main checkout>/.claude/worktrees/runner.
The runner stops here until the old state is moved by hand. See docs/adr/0009-runner-state-lives-in-the-repo.md.
```

An old state folder with no rows only prints `warning: empty old runner state folder <folder>. It can be removed.` and does not stop the run. `runner-status`, `runner-resolve` and a plain `--dry-run` print the same lines as warnings and go on, so they list the leftovers without stopping.

**The runner never migrates or deletes anything itself.** It does not copy, merge, move or remove an old folder or worktree. Do the steps below by hand, in this order:

1. **Stop and tell the user.** Do not start the steps on your own. The old rows are the record of what was stacked, and moving them is the user's decision. Say which folders and worktrees the message names and how many rows each has.
2. **Copy the old state into `.runner/`, never delete first.** From the main checkout, list the old `state.tsv` files, oldest first, and write down each one's line count and hash:

    ```bash
    ls -ltr <old folder>/state.tsv <other old folder>/state.tsv
    wc -l <old folder>/state.tsv <other old folder>/state.tsv
    shasum -a 256 <old folder>/state.tsv <other old folder>/state.tsv
    ```

    Join them with `cat`, oldest first, into `.runner/state.tsv.merged`. Do not sort, dedupe or edit: the runner takes the last row of an issue as its current status, so the order is the meaning. If `.runner/state.tsv` already has rows, it is one more file in that order: copy it aside with `cp -p` first. Copy the `issue-<n>/` folders too, keeping their times and never overwriting what is already in `.runner/` (`cp -Rpn <old folder>/issue-* .runner/`), and the logs: the `run.log` files joined the same way, and the newest `bootstrap.log`. Leave rows out only when the user says so (the first merge, in #345, left out a dry-run folder whose `failed` rows for closed issues would have printed a false "fix by hand").

3. **Check the copy before anything else.** If a check fails, stop and tell the user. Nothing has been deleted, so nothing is lost.
    - The line count of `.runner/state.tsv.merged` is the sum of the old files' counts. A file without a final newline would glue two rows together, and the count would come up short.
    - `cat <the files you joined, same order> | shasum -a 256` prints the same hash as `shasum -a 256 .runner/state.tsv.merged`, so the join is byte for byte.
    - Each old file still has the line count and hash from step 2, so nothing changed the sources.
    - Each copied `issue-<n>/` folder is in `.runner/`: `diff -rq` of the two is empty, unless both layouts had a folder of that number. Merge those files by hand, for example the two `sessions.tsv` files, old one first.

    When every check passes, put the merge in place with `mv .runner/state.tsv.merged .runner/state.tsv`.

4. **Remove the old build worktrees.** `git worktree list` shows them. Run `git worktree remove <path>` on each, without `--force`: git refuses a worktree with uncommitted or untracked changes, and that one holds work. Stop and tell the user. They can keep it by moving it under `.claude/worktrees/` with `git worktree move <path> <main checkout>/.claude/worktrees/<name>`, where the guard no longer looks. `runner` is a reserved name there. A worktree's Docker stack is not touched by any of this: see "Stop a worktree's stack".
5. **Move the old state folders to the Trash.** Do not use `rm`. On macOS, make a folder in the Trash and move them into it, so the old record stays recoverable until the user empties it:

    ```bash
    trash=~/.Trash/runner-old-layout-$(date +%Y%m%d-%H%M%S)
    mkdir "$trash"
    mv <old folder> <other old folder> "$trash"/
    ```

6. **Run again.** `scripts/runner-status.sh` runs the same scan as a warning, so it prints no legacy line once the old folders and worktrees are gone, and it lists the copied issues. Then start the run as usual.

## Sentry MCP

`.mcp.json` starts two Sentry MCP servers through the Sentry CLI (`sentry mcp`). Each is limited to one project in the `estima-6n` org: `sentry-server` to `js-crm-server` (Laravel) and `sentry-frontend` to `js-crm-frontend` (React). They use the CLI's login, so install the CLI and sign in once per machine:

```bash
curl -fsSL https://cli.sentry.dev/install | bash
```

```bash
sentry auth login
```

Without a login the two servers fail to connect, and nothing else is affected. Cloud sandboxes have no login, so they go without them.

## Git worktrees

A new worktree contains only tracked files. `.env`, `vendor/`, `node_modules/`, `public/build/` and `database/database.sqlite` are gitignored and are not copied, so run the bootstrap in each worktree.

- **Don't copy `.env` from the main checkout.** It holds local credentials. The bootstrap generates a fresh `APP_KEY` for each worktree, which is enough for tests.
- **Git hooks** are wired by husky. `core.hooksPath` is stored in the shared `.git/config`, so the first `npm ci` in any worktree sets it for all of them. Each worktree also needs its own `.husky/_`, which `npm ci` creates. Until then, git silently skips the hooks there. The bootstrap fails if `.husky/_` is missing and tells you to run `npx husky`. The pre-commit hook runs lint-staged: ESLint and Prettier on scripts, Pint on PHP, Prettier on Markdown. It checks staged files only: the full test suite, PHPStan and `tsc` run in CI. When covered code is staged without its doc, lint-staged also runs `scripts/docs-agent.php`: a headless `claude -p` run that can read the repo and edit only `docs/` (not `docs/adr/`), `GLOSSARY.md` and `CLAUDE.md`, with no shell. Its edits are staged into the same commit. A run over the timeout (300 s, set `DOCS_AGENT_TIMEOUT` to change it) or a failed run blocks the commit with a message; update the doc by hand and commit again.
- **Sail port clashes.** If two worktrees run Sail at the same time, `bash scripts/stack-up.sh` picks unused `APP_PORT`, `VITE_PORT` and `FORWARD_DB_PORT` values for each. Started by hand with `sail up`, the defaults are 80, 5173 and 3306, so set unused values in each `.env`.

### `main` updates when a session starts

A `SessionStart` hook in `.claude/settings.json` runs [`scripts/sync-main.sh`](../../scripts/sync-main.sh), which fetches and fast-forwards the main checkout's `main`, also for a session opened in a worktree. It never discards, stashes or merges. When it cannot move `main`, the session is told why, so commit or set aside what is in the way. It does nothing while a stacked run holds the lock or for a session started from inside a git command, such as the pre-commit docs agent, and it does not move a worktree that already exists: branch from `origin/main` there.

It installs and migrates nothing. It names `composer.lock`, `package-lock.json` or migrations when they changed.

### Checkout map

- **Your main checkout** (`js-crm`): your working copy. Keep it on a branch that is up to date with `origin/main`.
- **Feature worktrees** (`.claude/worktrees/<topic>`): one per branch, created with `git worktree add .claude/worktrees/<topic>`. They sit inside the main checkout and are gitignored, where Claude Desktop puts its session worktrees too (its "Inside the project" worktree setting), so nothing but `js-crm` sits beside the main checkout. Remove each one with `git worktree remove` when its PR merges. Its stack is the Compose project `js-crm-<topic>`, and `runner` is reserved for the build worktree below.
- **`.claude/worktrees/runner`:** the build worktree of a stacked run. It sits inside the main checkout, is gitignored, and the script creates it from `origin/main`. `--worktree <path>` builds somewhere else instead. `runner` is a reserved name: see the Compose project name under "Start a worktree's own stack".
- **`.runner/`:** the state and logs of a stacked run: `state.tsv`, `run.log`, `bootstrap.log`, `run.lock` and one `issue-<n>/` folder per ticket. It sits at the root of the main checkout and is gitignored. The review can't write into `.git`, so the state lives here instead. The runner finds it from the repository, not from the checkout it was started in, so any checkout or worktree of the repo resumes the same record. It is a working record and not a backup: `git clean -fdx` or deleting the checkout destroys it.

### One run at a time

A real run and `--uiux-dry-run` hold `.runner/run.lock` while they work, because both use the same build worktree and Docker stack. A second one refuses to start and names the pid that holds the lock. The lock is released when the run ends, including after a failure and on Ctrl-C or `kill`. A run stopped with `kill -9`, or a machine that went down, leaves the lock behind. The next run sees that its pid is gone (or now belongs to another process) and takes the lock over. A plain `--dry-run` and `--help` take no lock and create nothing, so they work while a run is going.

`scripts/runner-status.sh` reports a held or stale lock and changes nothing. `scripts/runner-start.sh` also looks for a running `implement-stack.sh` with `pgrep` before it starts, which is a quick check that works across checkouts. The lock is what decides.

**Start runs from the main checkout.** `scripts/runner-start.sh` changes into the toplevel of the checkout it was started in and runs that checkout's own `scripts/implement-stack.sh`, so from a Desktop session worktree it runs that worktree's copy of the scripts. The state and the build worktree still resolve to the main checkout, so the record is the same. A session worktree cut before the merge of #351 (`649aa25`) holds the old scripts, with the old state path that [ADR 0009](../adr/0009-runner-state-lives-in-the-repo.md) describes, and no lock or guard. Start from the main checkout, or from a worktree that contains that commit (`git merge-base --is-ancestor 649aa25 HEAD`). Desktop deleting the session worktree mid-run removes the folder the run works in, and the `git` calls it makes there start failing. Bash keeps reading the script itself, so the run breaks at those calls and not at the script.

A real run, `--uiux-dry-run` and `runner-start` also refuse to start while the earlier layout is still around: a sibling state folder that holds rows, or a build worktree outside `.claude/worktrees/` whose name ends in `-stack`. The message names the folder. `runner-status`, `runner-resolve` and `--dry-run` only warn. See [ADR 0009](../adr/0009-runner-state-lives-in-the-repo.md).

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
