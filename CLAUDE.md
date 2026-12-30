## Agent skills

### Issue tracker

GitHub Issues in `Estimaj/js-crm`, via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Domain docs

Single-context: `GLOSSARY.md` and `docs/adr/` at the repo root. See `docs/agents/domain.md`.

## Environments

Read `docs/agents/environments.md` before running Sail, the laravel-boost MCP, or migrations. Worktrees and cloud sandboxes start without `.env`, `vendor/` or `node_modules/`: run `scripts/bootstrap.sh` first. The stacked runner keeps its state in `.runner/` and builds in `.claude/worktrees/runner`, both inside the main checkout and gitignored (ADR 0009).

## Docs index

- [`GLOSSARY.md`](GLOSSARY.md): the domain vocabulary. Use these terms in issues, specs and code.
- [`docs/architecture.md`](docs/architecture.md): how the app is laid out.
- [`docs/golden-principles.md`](docs/golden-principles.md): the rules every change follows.
- [`docs/tech-debt.md`](docs/tech-debt.md): known shortcuts and how to record them.
- [`docs/deployment.md`](docs/deployment.md): deploying to the shared host over FTP, with `vendor.zip`.
- [`docs/components-ui.md`](docs/components-ui.md): syncing the shadcn/ui primitives in `components/ui` with upstream.
- Decision records:
    - [`docs/adr/0001-single-salon.md`](docs/adr/0001-single-salon.md): one salon per install.
    - [`docs/adr/0002-money-and-quantities-in-thousandths.md`](docs/adr/0002-money-and-quantities-in-thousandths.md): money and quantities stored in thousandths.
    - [`docs/adr/0003-stock-as-movement-ledger.md`](docs/adr/0003-stock-as-movement-ledger.md): stock kept as a ledger of movements.
    - [`docs/adr/0004-payments-as-rows.md`](docs/adr/0004-payments-as-rows.md): payments stored as rows.
    - [`docs/adr/0005-specs-in-github-issues.md`](docs/adr/0005-specs-in-github-issues.md): specs and tickets live in GitHub issues.
    - [`docs/adr/0006-structure-enforced-by-phpstan.md`](docs/adr/0006-structure-enforced-by-phpstan.md): folder layout enforced by PHPStan rules.
    - [`docs/adr/0007-code-is-english-ui-is-portuguese.md`](docs/adr/0007-code-is-english-ui-is-portuguese.md): code and names in English, screens in Portuguese.
    - [`docs/adr/0008-linked-expense-mirrors-obligation.md`](docs/adr/0008-linked-expense-mirrors-obligation.md): a linked Expense mirrors its Obligation.
    - [`docs/adr/0009-runner-state-lives-in-the-repo.md`](docs/adr/0009-runner-state-lives-in-the-repo.md): the runner's state and build worktree live inside the repo.
    - [`docs/adr/0010-frontend-tests-run-on-vitest.md`](docs/adr/0010-frontend-tests-run-on-vitest.md): frontend unit tests run on Vitest, with jsdom per file.
    - [`docs/adr/0011-components-ui-tracks-radix-vega.md`](docs/adr/0011-components-ui-tracks-radix-vega.md): `components/ui` tracks the shadcn radix-vega style.
    - [`docs/adr/0012-activity-entries-in-our-database.md`](docs/adr/0012-activity-entries-in-our-database.md): each Staff request is stored as an Activity entry, with what was sent and returned.
- Agent docs:
    - [`docs/agents/domain.md`](docs/agents/domain.md): how skills read the domain docs.
    - [`docs/agents/environments.md`](docs/agents/environments.md): running Sail, worktrees and cloud sandboxes.
    - [`docs/agents/issue-tracker.md`](docs/agents/issue-tracker.md): the GitHub Issues setup.
    - [`docs/agents/triage-labels.md`](docs/agents/triage-labels.md): the five triage labels and what each one means.
