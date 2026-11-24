# Quality

Quality grades for the layers and domains.

## Layers

Run `php scripts/generate-quality.php` to rewrite this section. It runs the checks and needs a coverage driver. Do not edit the table by hand.

- Backend checks: static analysis (`composer analyse`), code style (`composer lint`) and line coverage (`phpunit --coverage-text`).
- Frontend checks: lint (`npm run lint`) and type check (`npm run typecheck`). There is no frontend coverage.
- A: all checks pass and backend coverage is 80% or more. B: all checks pass and coverage is 50 to 79%. C: a check fails, or coverage is under 50%. The frontend is graded A or C.

<!-- quality:layers:start -->
<!-- quality:layers:end -->

> Domain grades come in a later ticket.
