# js-crm

An internal CRM for a single salon. Staff use it to manage their clients. There is one salon per install, so there is no tenant or branch handling (see [`GLOSSARY.md`](GLOSSARY.md) and [`docs/adr/0001-single-salon.md`](docs/adr/0001-single-salon.md)).

## Stack

- Laravel 12 with Inertia 2
- React 19 with TypeScript, Tailwind CSS 4, and shadcn/ui components
- MySQL 8.4 through Laravel Sail
- Tests with PHPUnit (in-memory SQLite), static analysis with Larastan, formatting with Pint and Prettier

## Getting started

Start the containers, then run the migrations and the Vite dev server:

```bash
vendor/bin/sail up -d
vendor/bin/sail artisan migrate
npm run dev
```

Run the checks before you open a pull request:

```bash
composer lint
composer analyse
npm run lint
npm run typecheck
npm run format:check
php artisan test
```

## Working on this repo with agents

This repo is set up for AI-assisted work with the [Matt Pocock engineering skills](https://github.com/mattpocock/skills) and two MCP servers. You stay in the loop at a few decision points. The agent does the rest.

### Before you start

1. **Start Sail first.** The Laravel Boost MCP server runs inside the `laravel.test` container. If you start Claude Code while Sail is down, the server fails with `service "laravel.test" is not running`. Run `vendor/bin/sail up -d` first.
2. **Use a branch.** `/mattpocock-skills:implement` commits to the branch you have checked out. Never run it on `main`.
3. **Install the skills plugin.** The skills are not in this repo. Each developer runs these once from the repo root, so the plugin is set for this project only:

   ```bash
   claude plugin marketplace add mattpocock/skills
   claude plugin install mattpocock-skills@mattpocock -s project
   ```
4. **Check the setup.** The skills read `docs/agents/issue-tracker.md` (GitHub Issues) and `docs/agents/domain.md` (single-context, with `GLOSSARY.md` and `docs/adr/` at the root). The `## Agent skills` block in `CLAUDE.md` points to both.

The project's MCP servers are declared in [`.mcp.json`](.mcp.json):

- **`shadcn`** (`npx shadcn@latest mcp`) lets the agent search and add shadcn/ui components from the registry.
- **`laravel-boost`** (`vendor/bin/sail artisan boost:mcp`) gives the agent Laravel-aware tools for routes, the database, and documentation.

### Feature flow

A feature starts as an idea and ends as a merged pull request. Each step below is one message from you or from Claude.

```mermaid
sequenceDiagram
    actor H as Human
    participant C as Claude
    participant G as GitHub

    H->>C: /mattpocock-skills:grill-with-docs with the feature idea
    C-->>H: Grill questions, one round at a time
    H->>C: Answer each round
    Note over H,C: Gate 1: shared understanding reached
    C->>G: /mattpocock-skills:to-spec publishes the spec issue (ready-for-agent)
    C-->>H: Ticket breakdown with blocked-by edges
    H->>C: Approve the breakdown
    Note over H,C: Gate 2: breakdown approved
    C->>G: /mattpocock-skills:to-tickets creates ticket issues (ready-for-agent)
    H->>C: /mattpocock-skills:implement issue N
    C-->>H: Proposed TDD seams
    H->>C: Approve the seams
    Note over H,C: Gate 3: seams approved
    Note over C: Red-green TDD slices, then /mattpocock-skills:code-review (Standards and Spec)
    C-->>H: Review findings
    H->>C: Fix or accept each finding
    Note over H,C: Gate 4: findings decided
    Note over C: Commit to the feature branch
    C->>G: Open the pull request
    H->>G: Review and merge
    Note over H,G: Gate 5: merge
```

Steps in order:

1. Run `/mattpocock-skills:grill-with-docs` and describe the feature. Claude asks questions in rounds, each with a recommended answer. Accept or change each one. It also updates `GLOSSARY.md` and adds ADRs for hard-to-reverse decisions.
2. Once you agree, Claude publishes the spec with `/mattpocock-skills:to-spec`. The issue gets the `ready-for-agent` label.
3. Run `/mattpocock-skills:to-tickets` on the spec. Claude proposes small vertical slices with blocked-by edges. Check the order and the dependencies before it creates the issues.
4. Pick a ticket and run `/mattpocock-skills:implement issue N` on your feature branch. Claude agrees the test seams with you, writes failing tests first, then implements.
5. `/mattpocock-skills:implement` runs `/mattpocock-skills:code-review` at the end. Read both reports and decide what to fix. Claude commits to your branch.
6. Open the pull request, review it, and merge it.

### Fix flow

Use the same gates for a bug. The difference is that the failing test comes first.

```mermaid
sequenceDiagram
    actor H as Human
    participant C as Claude
    participant G as GitHub

    H->>C: Point at issue N
    C->>G: Read the issue and its comments
    C-->>H: Confirm the reproduction
    H->>C: Confirm, or add context
    Note over H,C: Gate 1: reproduction confirmed
    Note over C: Write a failing test, fix until green
    Note over C: Typecheck, tests, two-axis code review
    C-->>H: Review findings
    H->>C: Fix or accept each finding
    Note over H,C: Gate 2: findings decided
    Note over C: Commit to the fix branch
    C->>G: Open the pull request
    H->>G: Review and merge
    Note over H,G: Gate 3: merge
```

### Where you decide

| Gate | When | What you decide |
| --- | --- | --- |
| 1 | End of `/mattpocock-skills:grill-with-docs` | That the design is understood and the terms are right |
| 2 | Before `/mattpocock-skills:to-tickets` publishes | The ticket size and the blocked-by edges |
| 3 | Before TDD starts | Which seams get tests |
| 4 | After `/mattpocock-skills:code-review` | Which findings to fix and which to accept |
| 5 | Pull request | Whether the change merges |

Each skill that writes to GitHub runs only after the gate before it.

### Skills

| Skill | Use it when | Notes |
| --- | --- | --- |
| `/mattpocock-skills:grill-with-docs` | Stress-testing a plan or design | Calls `grilling` and `domain-modeling`. Writes to `GLOSSARY.md` and `docs/adr/` |
| `/mattpocock-skills:to-spec` | The design is agreed and needs publishing | Creates a GitHub issue with the `ready-for-agent` label |
| `/mattpocock-skills:to-tickets` | A spec needs splitting into work items | Creates one issue per tracer-bullet slice with blocked-by edges |
| `/mattpocock-skills:implement` | Building a ticket or spec | Calls `/mattpocock-skills:tdd`, then `/mattpocock-skills:code-review`, then commits to the current branch |
| `/mattpocock-skills:tdd` | Test-first work, usually called by `/mattpocock-skills:implement` | Tests go through agreed seams only |
| `/mattpocock-skills:code-review` | Reviewing a diff against a fixed point | Two axes: Standards (repo rules and code smells) and Spec (does it match the issue) |
| `/mattpocock-skills:retro` | After a session, to improve the agent setup | Suggests changes to docs, checks, and skills. You pick which to apply |
| `/mattpocock-skills:setup-matt-pocock-skills` | Run once per repo, or to change the tracker | Already run for this repo. Writes `docs/agents/` and the `CLAUDE.md` block |

Support skills that other skills call: `grilling`, `domain-modeling`, `codebase-design`, `writing-for-agents`.

### Labels

GitHub's default labels (`bug`, `enhancement`, `documentation`, and so on) are unchanged. These five are the workflow's triage vocabulary. They are the canonical roles from `mattpocock/skills`, with the same names in this repo.

| Label | What it means | Who applies it | What happens next |
| --- | --- | --- | --- |
| `ready-for-agent` | Fully specified. An agent can implement it without more questions | `/mattpocock-skills:to-spec` and `/mattpocock-skills:to-tickets`, automatically | Run `/mattpocock-skills:implement issue N` on it |
| `ready-for-human` | Needs a person to implement, for example a design decision, access to an external system, or judgment that the agent should not make | You, when you file or triage the issue | A person does the work. `/mattpocock-skills:implement` should not be used on it |
| `needs-triage` | New and not yet evaluated | You, when filing an issue you have not sorted yet | Decide: add `ready-for-agent`, `ready-for-human`, or `needs-info`, or close as `wontfix` |
| `needs-info` | Waiting on the reporter for details | You | Remove it when the reporter replies, then re-triage |
| `wontfix` | Decided not to act on it | You | Close the issue and leave a comment with the reason |

The `triage` skill in the `mattpocock-skills` plugin can manage this queue automatically. This repo has not used it yet, so apply these labels by hand until it has.

### Checks and reviews

- CI runs the checks from [Getting started](#getting-started) on every push and pull request: `lint.yml` (Pint, PHPStan, Prettier, ESLint, tsc) and `tests.yml` (PHPUnit).
- The `/mattpocock-skills:code-review` report has two sections. A finding in one does not cancel a finding in the other. Decide on each.
- Claude does not merge pull requests. You do.

### Where knowledge lives

- [`CLAUDE.md`](CLAUDE.md): the short instructions the agent reads every session
- [`GLOSSARY.md`](GLOSSARY.md): the domain vocabulary. Use these terms in issues, specs, and code
- [`docs/adr/`](docs/adr/): decisions that are hard to reverse and had real alternatives
- [`docs/agents/`](docs/agents/): the tracker and domain configuration for the skills
- The skill instructions come from the `mattpocock-skills` plugin, not from this repo. Install it as described in [Before you start](#before-you-start)
