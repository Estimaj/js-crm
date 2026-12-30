# Deployment

The app runs on the same shared host as `website-livewire` and `website-admin` (cPanel, FTP). It gets its own folder, its own MySQL database and its own domain or subdomain.

Two GitHub Actions workflows put the app on the host:

| What                            | Workflow                                                                                    | When                                                           | Size                                                                                                      |
| ------------------------------- | ------------------------------------------------------------------------------------------- | -------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| App code, views, `public/build` | [`deploy_via_ftp.yml`](../.github/workflows/deploy_via_ftp.yml) (Deploy via FTP Production) | By hand, from Actions                                          | About 300 tracked files, plus 56 built assets on the first deploy. Later deploys send only changed files. |
| `vendor/`                       | [`upload_vendor_zip.yml`](../.github/workflows/upload_vendor_zip.yml) (Upload vendor.zip)   | By hand, on the first deploy and after `composer.lock` changes | One 8 MB zip                                                                                              |

`vendor/` goes up as a zip because the host is slow with it file by file. It holds about 6,400 production files, and the host counts each file as a transaction. The zip is one transfer, and you extract it on the server.

Nothing in these workflows touches the server's `.env`, `storage/` or database. The FTP action only uploads and never deletes files on the server.

## GitHub setup (once)

Repository → Settings → Secrets and variables → Actions.

Secrets (same names as the other two repos; the values can differ if this app has its own FTP account):

- `FTP_SERVER`: host name, with `:port` if it is not 21.
- `FTP_PRODUCTION_USERNAME`
- `FTP_PRODUCTION_PASSWORD`
- `SENTRY_AUTH_TOKEN` (optional): a Sentry organization token for `estima-6n` (Settings, Auth Tokens). The build uses it to upload source maps to the `js-crm-frontend` project, so browser errors show the real file and line, then deletes the maps from `public/build`. Unset, the build uploads nothing and browser stack traces stay minified.

Variables:

- `FTP_SERVER_DIR` (optional, default `/`): the app folder, relative to the FTP account's home, with a trailing slash (for example `crm/`). Set it when the FTP account is shared with other sites.
- `VITE_APP_NAME` (optional): the app name shown in the browser title. Vite writes it into the JavaScript at build time, so changing it needs a new deploy. Unset, the app shows "Laravel".
- `VITE_SENTRY_DSN` (optional): the DSN of the `js-crm-frontend` Sentry project. Like `VITE_APP_NAME` it is written in at build time. Unset, the browser sends nothing to Sentry. The build tags each deploy's browser errors with the commit SHA as the release.

The workflows use the `production` environment. GitHub creates it on the first run. Add required reviewers there if you want a manual approval before each upload.

## Server prerequisites

- **PHP 8.4**, the same version the workflows build `vendor/` with. The vendor platform check fails on an older PHP.
- PHP extensions: `dom`, `fileinfo`, `filter`, `iconv`, `libxml`, `mbstring`, `openssl`, `pdo_mysql`, `session`, `tokenizer`, `ctype`. Most hosts have them enabled.
- A MySQL database and user, created in cPanel.
- Cron jobs, for [the scheduler](#the-scheduler).
- The domain or subdomain's **document root set to the app folder's `public/` folder**. The app is not meant to be reachable from its root.

## First deploy

1. Add the secrets and variables above.
2. Run **Deploy via FTP Production** from the Actions tab and wait for a green run.
3. Run **Upload vendor.zip**. The folder is empty, so it uploads without `force`.
4. In cPanel File Manager, open the app folder, extract `vendor.zip` next to `artisan` (overwrite if asked), then delete `vendor.zip`. The workflow prints this reminder as a warning.
5. Create the server `.env` in the app folder, starting from `.env.example`. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, the `DB_*` values from cPanel and the mail settings. For Sentry, set `SENTRY_LARAVEL_DSN` to the `js-crm-server` project's DSN, `SENTRY_ENABLE_LOGS=true` and `LOG_STACK=single,sentry_logs`. Leave `SENTRY_TRACES_SAMPLE_RATE` unset, so every request is traced. Do not commit this file.
6. In the cPanel Terminal, from the app folder:

    ```bash
    php artisan key:generate --force
    php artisan package:discover --ansi
    php artisan migrate --force
    php artisan optimize
    ```

7. Set `storage/` and `bootstrap/cache/` to 775, so the web server can write logs, sessions and the compiled views. Keep everything else at 755 for folders and 644 for files. Do not use 777.
8. Check the site and `https://<domain>/up`, which answers when the app boots. Read `storage/logs/laravel.log` if anything fails.
9. Add [the scheduler's cron entry](#the-scheduler).
10. [Check that a new Activity entry shows your own address](#check-the-recorded-address).

If the host has no Terminal, ask the host to enable one or to run SSH. Do not run migrations through a web route.

## Every later deploy

1. Run **Deploy via FTP Production** by hand, from Actions or with `gh workflow run deploy_via_ftp.yml`. It uploads the changed files. Pushes and merges to `main` do not deploy.
2. In the Terminal, run:

    ```bash
    php artisan optimize:clear
    php artisan optimize
    ```

    Config, routes and views cached on the server survive uploads, so without this step the site can run old settings.

3. If the commit adds a migration, run `php artisan migrate --force`. Migrations never run on their own.
4. If the commit changes `composer.lock` (the commit's file list on GitHub shows it), run **Upload vendor.zip**, extract it over `vendor/` and delete the zip. Then repeat steps 2 and 3.

After the first deploy that brings Activity entries, add [the scheduler's cron entry](#the-scheduler) and [check the recorded address](#check-the-recorded-address). Both are done once.

The upload does not delete old files on the server. When you delete a file in git, delete it in File Manager too.

## The scheduler

Laravel's scheduler runs the daily jobs. There is one: at midnight, `model:prune` deletes Activity entries older than 30 days. It needs one cron entry on the host, added once under Cron Jobs in the control panel, every minute:

```bash
* * * * * cd /home/<user>/<app folder> && <path to php 8.4> artisan schedule:run >> /dev/null 2>&1
```

Cron's `php` is often an older version, so give the full path. In the Terminal, `which php` prints it, and `<that path> -v` should say 8.4.

To check the job, run `php artisan schedule:test` in the Terminal and pick `model:prune`. It runs the job at once, the way cron will, and deletes only what is already older than 30 days. An error about `proc_open` means the host has turned off the function the scheduler needs to start a job.

## Activity entries

Each request a Staff member makes is stored in the `activity_entries` table ([ADR 0012](adr/0012-activity-entries-in-our-database.md)). There is no screen: read it in phpMyAdmin.

### Turn recording off

Recording is on without any setting. To stop it, add this line to the server's `.env`:

```text
ACTIVITY_LOG_ENABLED=false
```

Then rebuild the config cache, or the app keeps reading the old setting:

```bash
php artisan config:cache
```

To record again, delete the line and rebuild the cache. The daily pruning runs either way.

### Check the recorded address

The site is served through Cloudflare, and the app trusts Cloudflare's address ranges, and nothing else, to name the visitor. After deploying, sign in, open a page, and run:

```sql
SELECT created_at, address, ip_address
FROM activity_entries
ORDER BY id DESC
LIMIT 5;
```

`ip_address` should be your own public address, which may be IPv4 or IPv6. The sign-in and password reset limits count by the same address. If it is one of [Cloudflare's](https://www.cloudflare.com/ips/), compare that list with `app/Support/CloudflareRanges.php`. If it is neither, something else on the host sits between Cloudflare and the app.

### Queries

Change the values in quotes and run in phpMyAdmin. Times are in the app's time zone (`APP_TIMEZONE`). `input` and `output` hold JSON text, and `trimmed` or `truncated` is 1 when part of it was left out.

One Staff member's day:

```sql
SELECT created_at, method, address, status, duration_ms, input, output, trimmed, truncated, trace_id
FROM activity_entries
WHERE user_id = (SELECT id FROM users WHERE email = 'name@example.com')
  AND DATE(created_at) = '2026-01-31'
ORDER BY id;
```

Every entry of one trace id, such as the one on a Sentry error:

```sql
SELECT created_at, user_id, method, address, status, duration_ms, input, output, trimmed, truncated
FROM activity_entries
WHERE trace_id = '0123456789abcdef0123456789abcdef'
ORDER BY id;
```

Sign-ins from one IP address. Failed sign-ins are not recorded, so these are the ones that worked:

```sql
SELECT activity_entries.created_at, users.name, users.email, activity_entries.status, activity_entries.user_agent
FROM activity_entries
LEFT JOIN users ON users.id = activity_entries.user_id
WHERE activity_entries.ip_address = '203.0.113.7'
  AND activity_entries.method = 'POST'
  AND activity_entries.address = '/login'
ORDER BY activity_entries.id;
```

A browser that ticked "Lembrar-me" comes back without signing in, so to see everything from an address, drop the last two conditions.

## What Sentry receives

- **Every trace.** Both sides sample 100%, so page visits can be counted. A `SENTRY_TRACES_SAMPLE_RATE` line in the server's `.env` overrides the server's rate, so remove it or set it to `1.0`.
- **The Staff member's id**, and no name or IP address. An email reaches Sentry only inside the request body of a server error (below).
- **No search text in addresses.** The values of `search`, `q[...]` and `email` in addresses are replaced with `[Filtered]`, as is the SQL in a failed query's message. Cookies and SQL values are not sent. The server sends the request body with an error, to debug with, and never with a trace, so it can hold what Staff typed, such as a Client's name and phone. `password`, `password_confirmation`, `current_password`, `token` and `_token` are masked in it, and both sides mask the token in a password reset link. The browser does this in `resources/js/lib/sentry-scrub.ts` and the server in `app/Support/SentryScrubber.php`: add a new parameter that holds typed text to both, and to `url_query_params` in `config/sentry.php`.
- **Replays** mask text, inputs and the page data Inertia writes into the HTML. They are uploaded uncompressed, so that the search text in them can be filtered.
- **No cache spans or breadcrumbs**, because the sign-in rate limiter's cache key holds the email and IP address.

### Most visited pages

The [Most visited pages](https://estima-6n.sentry.io/dashboard/6993986/) dashboard counts the browser's `pageload` and `navigation` spans, grouped by the Inertia page (`clients/index`, `clients/history`). A search, filter or period change stays on the same page and is not counted. A full reload is. Ad blockers can stop the browser from reporting, so treat the figures as a close count, not an exact one.

The dashboard lives in Sentry, not in this repository. To rebuild it, add a table widget on the spans dataset with the columns `transaction`, `count()` and `count_unique(user)`, sorted by `-count()`, filtered by:

```text
project:js-crm-frontend environment:production span.op:[pageload,navigation] has:user
```

The browser stores the Staff member's id in a span attribute named `user`, with the value `id:<n>`. It does not use `user.id`, which the server uses, so a filter on `user.id` matches no browser span. To follow one Staff member across both projects, filter the browser spans by `user:"id:<n>"` and the server spans by `user.id:<n>`.

## Rollback

Revert the bad commit on `main` and push. Then run **Deploy via FTP Production** by hand to send the reverted code. If the reverted commit has a different `composer.lock`, run **Upload vendor.zip** with `force` checked, then extract it. Migrations are not reverted automatically, so run `php artisan migrate:rollback --step=1` yourself if the bad commit added one.

## Known gaps

- FTP sends the password unencrypted. If the host supports FTPS, change `protocol` in the deploy workflow to `ftps` and use `FTP_TLS` in the vendor script.
- The deploy does not check CI. It runs only when you start it. `tests.yml` and `lint.yml` run on pull requests, so check that they passed on the pull request that brought the change.
- Nothing runs after the upload. Migrations and cache rebuilds are the manual steps above. The admin app runs them from a scheduled `deployment:handle` command. That command is not used here.
- Client files are stored in `storage/app/private/`. The deploy never touches that folder. Back it up separately.
