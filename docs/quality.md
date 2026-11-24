# Quality

Quality grades for the layers and domains.

## Layers

Run `php scripts/generate-quality.php` to rewrite this section. It runs the checks and needs a coverage driver. Do not edit the table by hand.

- Backend checks: static analysis (`composer analyse`), code style (`composer lint`) and line coverage (`phpunit --coverage-text`).
- Frontend checks: lint (`npm run lint`) and type check (`npm run typecheck`). There is no frontend coverage.
- A: all checks pass and backend coverage is 80% or more. B: all checks pass and coverage is 50 to 79%. C: a check fails, or coverage is under 50%. The frontend is graded A or C.

<!-- quality:layers:start -->
<!-- quality:layers:end -->

## Domains

The same command rewrites this section. `scripts/quality-domains.json` maps path patterns to the six glossary domains: People, Scheduling, Services, Stock, Payments and Costs. Each domain lists `files` (code, migrations included) and `tests`. Add a new file to the matching domain's patterns, or the domain stays under-counted. Do not edit the table by hand.

- Not started: no file matches the domain's `files` patterns.
- C: the domain has files and no matching test.
- B: the domain has files and tests, and the backend layer is not A.
- A: the domain has files and tests, and the backend layer is A.

<!-- quality:domains:start -->

| Domain     | Grade | Matching           |
| ---------- | ----- | ------------------ |
| People     | A     | 34 files, 10 tests |
| Scheduling | A     | 19 files, 6 tests  |
| Services   | A     | 10 files, 1 tests  |
| Stock      | A     | 38 files, 4 tests  |
| Payments   | A     | 6 files, 2 tests   |
| Costs      | A     | 6 files, 1 tests   |

<!-- quality:domains:end -->
