# Quality

Quality grades for the layers and domains.

Pre-commit regenerates this doc and stages it when a commit touches graded code: `app/`, `resources/js/`, `tests/` or `database/` (`scripts/quality-precommit.php`). A commit that touches none of them skips it. The checks run in parallel and the time taken is printed.

## Layers

Run `php scripts/generate-quality.php` to rewrite this section. It runs the checks and needs a coverage driver. Do not edit the table by hand.

- Backend checks: static analysis (`composer analyse`), code style (`composer lint`) and line coverage (`phpunit --coverage-text`).
- Frontend checks: lint (`npm run lint`) and type check (`npm run typecheck`). There is no frontend coverage.
- A: all checks pass and backend coverage is 80% or more. B: all checks pass and coverage is 50 to 79%. C: a check fails, or coverage is under 50%. The frontend is graded A or C.

<!-- quality:layers:start -->

| Layer    | Grade | Checks                                                     |
| -------- | ----- | ---------------------------------------------------------- |
| Backend  | A     | static analysis pass, code style pass, line coverage 97.4% |
| Frontend | A     | lint pass, type check pass                                 |

<!-- quality:layers:end -->

## Domains

The same command rewrites this section. `scripts/quality-domains.json` maps path patterns to the eight glossary domains: People, Appointments, Services, Stock, Payments, Costs, Expenses and Results. Each domain lists `files` (code, migrations included) and `tests`. Add a new file to the matching domain's patterns, or the domain stays under-counted. Do not edit the table by hand.

- Not started: no file matches the domain's `files` patterns.
- C: the domain has files and no matching test.
- B: the domain has files and tests, and the backend layer is not A.
- A: the domain has files and tests, and the backend layer is A.

<!-- quality:domains:start -->

| Domain       | Grade | Matching           |
| ------------ | ----- | ------------------ |
| People       | A     | 34 files, 10 tests |
| Appointments | A     | 22 files, 6 tests  |
| Services     | A     | 19 files, 2 tests  |
| Stock        | A     | 38 files, 5 tests  |
| Payments     | A     | 6 files, 2 tests   |
| Costs        | A     | 6 files, 1 tests   |
| Expenses     | A     | 18 files, 11 tests |
| Results      | A     | 7 files, 3 tests   |

<!-- quality:domains:end -->
