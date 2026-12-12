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
npm run test
```

Worktrees and the stacked script run without Sail. See [`docs/agents/environments.md`](docs/agents/environments.md).

## Working on this repo with agents

This repo is set up for AI-assisted work with the [Matt Pocock engineering skills](https://github.com/mattpocock/skills) and two MCP servers. You stay in the loop at a few decision points. The agent does the rest.

### Before you start

1. **Start Sail for the app.** The Laravel Boost MCP server runs inside the `laravel.test` container. If you start Claude Code while Sail is down, the server fails with `service "laravel.test" is not running`. Run `vendor/bin/sail up -d` first. Worktrees and the stacked script don't need Sail.
2. **Use a branch.** `/mattpocock-skills:implement` commits to the branch you have checked out. Never run it on `main`.
3. **Install the skills plugin.** The skills are not in this repo. Each developer runs these once from the repo root, so the plugin is set for this project only:

    ```bash
    claude plugin marketplace add mattpocock/skills
    claude plugin install mattpocock-skills@mattpocock -s project
    ```

4. **Check the setup.** The skills read [`docs/agents/issue-tracker.md`](docs/agents/issue-tracker.md) (GitHub Issues), [`docs/agents/triage-labels.md`](docs/agents/triage-labels.md) (the five labels) and [`docs/agents/domain.md`](docs/agents/domain.md) (single-context, with `GLOSSARY.md` and `docs/adr/` at the root). The `## Agent skills` block in `CLAUDE.md` points to them.

The project's MCP servers are declared in [`.mcp.json`](.mcp.json):

- **`shadcn`** (`npx shadcn@latest mcp`) lets the agent search and add shadcn/ui components from the registry.
- **`laravel-boost`** (`vendor/bin/sail artisan boost:mcp`) gives the agent Laravel-aware tools for routes, the database, and documentation.

### Feature flow

A feature starts as an idea and ends as merged pull requests. Each step below is one message from you or from Claude. You type the workflow commands yourself. Claude names the next command and waits for you.

```mermaid
sequenceDiagram
    actor H as You
    participant C as Claude
    participant G as GitHub

    H->>C: /mattpocock-skills:grill-with-docs with the idea or spec issue
    C-->>H: Grill questions, one round at a time
    H->>C: Answer each round
    Note over H,C: Gate 1: shared understanding reached
    H->>C: /mattpocock-skills:to-spec, in the same conversation
    C->>G: Publish the spec issue (ready-for-agent)
    H->>C: /mattpocock-skills:to-tickets on the spec
    C-->>H: Ticket breakdown with blocked-by edges
    H->>C: Approve the breakdown
    Note over H,C: Gate 2: breakdown approved
    C->>G: Create the ticket issues (ready-for-agent, Parent section)
    C-->>H: Proposes a stacked run, with the dry-run queue
    H->>C: Yes, start it
    Note over C: Stacked run: TDD, code review, CI, one PR per ticket
    C->>G: Open the stacked pull requests
    H->>G: Review and merge each pull request, bottom-up
    Note over H,G: Gate 5: merge
```

Steps in order:

1. Type `/mattpocock-skills:grill-with-docs` with the spec issue or the idea. Start every feature this way, naming what you are grilling, so the grill stays on it. Claude asks questions in rounds, each with a recommended answer. Accept or change each one. It also updates `GLOSSARY.md` and adds ADRs for hard-to-reverse decisions.
2. Once you agree, type `/mattpocock-skills:to-spec` in the same conversation. It writes the spec from what you have agreed, without interviewing you again, and publishes it with the `ready-for-agent` label. Re-read the spec against your answers before the next step.
3. Type `/mattpocock-skills:to-tickets` with the spec number. Claude proposes small vertical slices with blocked-by edges. Check the order and the dependencies before it creates the issues. Each ticket gets a `## Parent` section and the `ready-for-agent` label.
4. Build the tickets by one of two paths:
    - **Several tickets:** the stacked run. See [Stacked tickets](#stacked-tickets).
    - **One ticket:** type `/mattpocock-skills:implement issue N` on your feature branch. Claude agrees the test seams with you, writes failing tests first, then implements.
5. Review. In a single-ticket run, `/mattpocock-skills:implement` runs `/mattpocock-skills:code-review` at the end. Read both reports and decide what to fix. In a stacked run, the script runs the review and feeds findings back, and you read each pull request.
6. Claude opens the pull requests. You review and merge them. Claude does not merge.
7. When the last child ticket of a spec merges, close the spec.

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

| Gate      | When                                                   | What you decide                                                           |
| --------- | ------------------------------------------------------ | ------------------------------------------------------------------------- |
| 1         | End of `/mattpocock-skills:grill-with-docs`            | That the design is understood and the terms are right                     |
| 2         | Before `/mattpocock-skills:to-tickets` publishes       | The ticket size and the blocked-by edges                                  |
| 3         | Before TDD starts (single ticket)                      | Which seams get tests                                                     |
| Run start | Before a stacked run starts                            | Yes or no to Claude's proposal, shown with the dry-run queue and PR bases |
| 4         | After `/mattpocock-skills:code-review` (single ticket) | Which findings to fix and which to accept                                 |
| 5         | Each pull request                                      | Whether the change merges                                                 |

Each skill that writes to GitHub runs only after the gate before it. A stacked run has no seam or findings gate of its own. Its gate is the start, and each pull request is reviewed at merge.

### Stacked tickets

`scripts/implement-stack.sh` builds the tickets of a spec as a stack: one branch and one pull request per ticket, each based on the one before. Use it when a spec has several tickets. Use `/mattpocock-skills:implement issue N` for a single ticket.

Before a run starts, Claude checks that no run is already active, runs `--dry-run`, shows you the queue and each pull request's base, and asks whether to start. It starts only after you say yes.

From Claude, `/runner-start` does those steps for a spec (`spec N`), a ticket (`issue N`) or a list of tickets, and `/runner-status` reports progress, including what is running now and what has failed.

- **Queue.** The open issues labelled `ready-for-agent` that have a `## Parent` heading, lowest number first. An issue waits until every open blocker is in the stack. A spec has no `## Parent` heading, so the script never picks one.
- **State.** The script keeps its record of stacked issues in `.runner/` at the root of the main checkout, which is gitignored, and builds in `.claude/worktrees/runner`. Both are found from the repository, so a run resumes where it stopped from any checkout or worktree. Only one real run goes at a time: it holds `.runner/run.lock`, and `/runner-status` reports the lock. See [ADR 0009](docs/adr/0009-runner-state-lives-in-the-repo.md).
- **Run.** Once started, the run is unattended. For each ticket it implements, runs the reviews (the UI/UX check starts with them and does not wait for CI), waits for CI, and feeds failures back, up to `--max-rounds` attempts. It builds in a separate worktree, so your main checkout is not touched. A ticket that still fails stops the run. Fix it, then run the script again.
- **Flags.** `--dry-run` prints the queue and creates nothing, not even the state folder. `--issues 8,9,10` takes these issues in this order. `--base <branch>` sets the root of the stack (default `main`). `--max-rounds`, `--max-issues`, `--model`, `--effort` and `--repo` are also available. The script's header lists them all.
- **Requirements.** `git`, `gh` (logged in), `jq`, `perl`, the `claude` CLI, and the host prerequisites in [`docs/agents/environments.md`](docs/agents/environments.md).

Review each pull request at merge, bottom-up, the same as any other pull request.

### Skills

The workflow skills below set `disable-model-invocation`. You type them, and Claude can't start them itself. Claude names the next one.

| Skill                                         | Use it when                                                         | Notes                                                                                                     |
| --------------------------------------------- | ------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| `/mattpocock-skills:grill-with-docs`          | Stress-testing a plan or design                                     | Calls `grilling` and `domain-modeling`. Writes to `GLOSSARY.md` and `docs/adr/`                           |
| `/mattpocock-skills:to-spec`                  | The design is agreed and needs publishing                           | Run in the same conversation as the grill. Creates a GitHub issue with the `ready-for-agent` label        |
| `/mattpocock-skills:to-tickets`               | A spec needs splitting into work items                              | Creates one issue per tracer-bullet slice, with a `## Parent` section and blocked-by edges                |
| `/mattpocock-skills:implement`                | Building a single ticket or spec                                    | Calls `/mattpocock-skills:tdd`, then `/mattpocock-skills:code-review`, then commits to the current branch |
| `/mattpocock-skills:tdd`                      | Test-first work, usually called by `/mattpocock-skills:implement`   | Tests go through agreed seams only                                                                        |
| `/mattpocock-skills:code-review`              | Reviewing a diff against a fixed point                              | Two axes: Standards (repo rules and code smells) and Spec (does it match the issue)                       |
| `/mattpocock-skills:retro`                    | After a session, to improve the agent setup                         | Suggests changes to docs, checks, and skills. You pick which to apply                                     |
| `/mattpocock-skills:setup-matt-pocock-skills` | Run once per repo, or to change the tracker                         | Already run for this repo. Writes `docs/agents/` and the `CLAUDE.md` block                                |
| `/runner-start`                               | Running the stacked runner on a spec, a ticket or a list of tickets | Shows the queue and asks before it pushes branches and opens pull requests. Refuses while a run is going  |
| `/runner-status`                              | Checking progress on a stacked run                                  | Read-only                                                                                                 |

Support skills that other skills call: `grilling`, `domain-modeling`, `codebase-design`, `writing-for-agents`.

### Labels

GitHub's default labels (`bug`, `enhancement`, `documentation`, and so on) are unchanged. These five are the workflow's triage vocabulary, defined in [`docs/agents/triage-labels.md`](docs/agents/triage-labels.md).

| Label             | What it means                                                                                                                        | Who applies it                                                                  | What happens next                                                                                                         |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| `ready-for-agent` | Fully specified, ready for an AFK agent. Specs and tickets both carry it                                                             | `/mattpocock-skills:to-spec` and `/mattpocock-skills:to-tickets`, automatically | Tickets: built by a stacked run, or by `/mattpocock-skills:implement issue N`. A spec is done when its last ticket merges |
| `ready-for-human` | Needs a person to implement, for example a design decision, access to an external system, or judgment that the agent should not make | You, when you file or triage the issue                                          | A person does the work. `/mattpocock-skills:implement` should not be used on it                                           |
| `needs-triage`    | New and not yet evaluated                                                                                                            | You, when filing an issue you have not sorted yet                               | Decide: add `ready-for-agent`, `ready-for-human`, or `needs-info`, or close as `wontfix`                                  |
| `needs-info`      | Waiting on the reporter for details                                                                                                  | You                                                                             | Remove it when the reporter replies, then re-triage                                                                       |
| `wontfix`         | Decided not to act on it                                                                                                             | You                                                                             | Close the issue and leave a comment with the reason                                                                       |

The ticket contract is in [`docs/agents/issue-tracker.md`](docs/agents/issue-tracker.md): the `ready-for-agent` label, the `## Parent` section and the blocked-by edges. The `triage` skill can manage this queue. This repo applies these labels by hand.

### Checks and reviews

- CI runs the checks from [Getting started](#getting-started). `lint.yml` (Pint, PHPStan, Prettier, ESLint, tsc, Vitest) runs on pushes to `develop` and `main` and on every pull request. `tests.yml` (PHPUnit) runs on every pull request; start it by hand with `coverage` ticked for a coverage report.
- The `/mattpocock-skills:code-review` report has two sections. A finding in one does not cancel a finding in the other. Decide on each.
- Claude does not merge pull requests. You do.

### Where knowledge lives

- [`CLAUDE.md`](CLAUDE.md): the short instructions the agent reads every session. Its docs index points to every doc in the repo: the glossary, the architecture notes, the decision records and the agent docs
- The `mattpocock-skills` skill instructions come from the plugin, not from this repo. Install it as described in [Before you start](#before-you-start). The runner skills (`/runner-start`, `/runner-status`) are the exception: they live in `.claude/skills/` in this repo
