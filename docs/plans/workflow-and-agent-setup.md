# Workflow and agent setup plan

Status: decisions settled by grilling on 2026-11-24. Plan step 2 is written on branch `docs/workflow-readme` in the worktree `../js-crm-workflow-docs`. It is not committed or pushed, and no PR is open. Plan step 1 (C4) is still open. Nothing in B or C is implemented yet.
Date: 2026-11-24.
Scope: the feature workflow in [README.md](../../README.md), the stacked PR script, and the environment fixes from today's retro.

## What today's chats show

Four parts of the README workflow break in practice.

1. **No entry command.** Six of today's design sessions began with free text or an article link, not with `/mattpocock-skills:grill-with-docs`: 5bc389f8, d2b741b5, 7a0e7f60, 6d9217e4, cd300057, 83cd3659. The grill ran without its skill and was not tied to a spec issue. In 9f829467 it drifted off the spec ("we should go back to the main track").

2. **Claude can't run the workflow skills.** `grill-with-docs`, `to-spec`, `to-tickets` and `implement` all set `disable-model-invocation: true` in the plugin, so Claude can't start them through the Skill tool. In 7a0e7f60 the call was refused. In 5bc389f8, d2b741b5, 6d9217e4 and cd300057 the agent read the SKILL.md and carried out the steps inline, outside the skill's own run. The README sequence diagram shows Claude publishing with `/to-spec`, which isn't possible.

3. **The stacked script isn't in the README.** The README ends at a manual `implement` and a PR. The script is how tickets get built now (`scripts/implement-stack.sh`). Sessions started it from chat and then had to ask for status: 68c98349 ("lets run the script for the PR stacks", then "give me the status"), 3c13fb54 ("what task are the script picking?", then "Stop and restart").

4. **The queue trusts local state, not GitHub.** `build_queue` skips issues recorded in the script's state file (in `../<repo>-implement-stack/`). It doesn't check for existing PRs. A fresh state directory would put Estimaj/js-crm#81 back in the queue, although #81 to #85 all have open PRs (#95, #96, #98, #100, #101). Today's dry run is correct only because the local state remembers them. In 3c13fb54 you reported that some issues "had already a PR and are now merge[d]".

Smaller gaps:

- The queue needs a `## Parent` heading, which `to-tickets` writes (its SKILL.md, line 86). Neither the README nor [docs/agents/issue-tracker.md](../agents/issue-tracker.md) mentions it.
- The README says to start Sail first. Worktrees and the script run host-only, as [docs/agents/environments.md](../agents/environments.md) describes. The two instructions disagree.
- Nothing says what happens to a spec issue once its tickets exist. In bb2f8dd3 you asked what to do with two concluded specs. Settled in D3.
- Estimaj/js-crm#74 is a spec and carries `ready-for-agent`. The README defined that label as "an agent can implement it without more questions", which a spec isn't. Settled in D4.
- Stacked PRs carry `Closes #N` in their body. GitHub applies closing keywords only when a PR merges into the default branch, so a stacked PR leaves its issue open until the stack reaches main.
- 40eff05f reviewed PR Estimaj/js-crm#91 after it had merged. In the README, Gate 4 (review) comes before the merge.

## Target workflow

Each step names the command you type. Claude's job is to name the next command, and to propose a stacked run, not to run a gated skill itself.

| Step | You type | Output | Gate |
| --- | --- | --- | --- |
| 1 | `/mattpocock-skills:grill-with-docs <spec issue or idea>` | Decisions, `GLOSSARY.md` and ADR updates | 1: shared understanding |
| 2 | `/mattpocock-skills:to-spec`, in the same conversation as the grill | One spec issue | none |
| 3 | `/mattpocock-skills:to-tickets <spec number>` | Child issues with `## Parent`, `ready-for-agent` and blocked-by edges | 2: breakdown approved before it publishes |
| 4 | Say yes to Claude's proposal. Claude first runs `scripts/implement-stack.sh --dry-run` and shows the queue and PR bases. It starts the run only when no run is active and you say yes | One PR per ticket, each based on the one before | 3 and 4 run inside the script (D2). 5: you review and merge bottom-up |
| 4b | `/mattpocock-skills:implement issue N` on a branch | One PR | the same gates as today |
| 5 | Close the spec when its last child merges (D3) | none | none |

## Plan

### A. README and docs (no code)

- **A1.** Rewrite the feature flow. Each step shows the command you type and what Claude does. Remove the wording that has Claude publishing with `/to-spec`, and say that `to-spec` runs in the same conversation as the grill (Q6).
- **A2.** Add a "Stacked tickets" section: when to use it, the queue rule, the flags (`--dry-run`, `--issues`, `--base`, `--max-rounds`, `--max-issues`), and how to check status (B2). It also states the proposal rule (D2, Q7): Claude checks for an active run, runs `--dry-run`, shows the queue and PR bases, and starts only after you say yes.
- **A3.** Document the contract the script depends on: the `ready-for-agent` label, the `## Parent` heading, and blocked-by edges. Put it in [docs/agents/issue-tracker.md](../agents/issue-tracker.md) and link it from the README.
- **A4.** Start rule: begin each feature with `grill-with-docs` and name the spec or idea it grills.
- **A5.** Environments: say which work is host-only (worktrees, the script) and which runs in Sail (the app).
- **A6.** Spec lifecycle and label rule. The spec closes when its last child merges (D3). Specs and tickets both carry `ready-for-agent` (D4). The README uses the triage skill's wording for it: "fully specified, ready for an AFK agent."
- **A7.** Add the script to the "Where you decide" table.
- **A8.** Add `docs/agents/triage-labels.md` with the five default labels (Q5).

Files: `README.md`, `docs/agents/issue-tracker.md`, `docs/agents/triage-labels.md`.

### B. Stacked script (one PR, code)

- **B1. Queue from GitHub.** An issue counts as already stacked when a PR exists with head `feat/issue-N-*`, open or merged. The state file becomes a cache. Acceptance: a dry run with an empty state directory skips #81 to #85 and starts at #86.
- **B2. `--status`.** Print the queue, the stack chain, each PR's state and base, the last attempt per issue, and whether a run is active. This answers "what is it picking" and "is it stuck". The proposal flow in D2 depends on the "is a run active" answer.
- **B3. Lock per state directory**, so two runs can't work the same issues. The same lock answers "already running" for the proposal flow.
- **B4. Allowlist fix.** Change `Bash(vendor/bin/*)` to also allow `Bash(./vendor/bin/*)` in `CLAUDE_ALLOW` at [scripts/implement-stack.sh:72](../../scripts/implement-stack.sh). It has the same scope, so it fixes a mismatch and doesn't loosen the policy. Don't add `python3` or `git -C`.
- **B5. Optional.** Close each issue explicitly when its PR merges, so the issue list matches reality. B1 doesn't depend on it.

Files: `scripts/implement-stack.sh`. The branch must start from `origin/main`, not from the stale local checkout (C4).

### C. Environment fixes from the retro

- **C1.** In `docs/agents/environments.md`, add two things: the autoload gotcha (after moving or renaming classes, run `composer dump-autoload`; if Structure tests fail with no code change, look for leftover fixture files), and a checkout map (which directory is for what, and the `../<repo>-stack` and `../<repo>-implement-stack` naming).
- **C2.** Headless prompts. Create files with the Write tool, not heredocs in Bash, and make one plain command per Bash call. The prompts are built in `implement()` and `review()` in `scripts/implement-stack.sh`.
- **C3.** `scripts/bootstrap.sh` checks that `core.hooksPath` points at an existing directory, and runs husky if it doesn't. This belongs to Estimaj/js-crm#82. Add it there as a comment rather than opening a new issue.
- **C4.** Rebase or switch this checkout onto `origin/main`. It is 36 commits behind. This is your action.

### D. Decisions (settled by grilling, 2026-11-24)

- **D1. Chaining the skills.** Keep the four skills user-invoked. The README says you type each command, and Claude names the next one. (Q1)
- **D2. Unattended stack, with a proposal.** Once started, the script runs seams and review without you (Gates 3 and 4), and you review each PR at Gate 5. Claude doesn't start a run on its own. When no run is active, it runs `--dry-run`, shows the queue and PR bases, and proposes the command. It starts the run only after you say yes. (Q2, Q7)
- **D3. Spec lifecycle.** The spec issue closes when its last child ticket merges. (Q3)
- **D4. Labels.** Follow the skills. `to-spec` applies `ready-for-agent` to the spec itself, and the `to-tickets` template sets it on each ticket. Specs and tickets both carry the label. The script still picks only issues with a `## Parent` heading, so it never picks a spec. The README uses the triage skill's wording: "fully specified, ready for an AFK agent." (Q4)
- **Q5.** Write `docs/agents/triage-labels.md` with the five default labels. The setup skill writes that file when the triage skill is installed, and it is installed here.
- **Q6.** `to-spec` runs in the same conversation as the grill, as the aihero page describes the main flow. README step 2 changes to match.

### E. Order of work

1. You do C4.
2. A: README, `docs/agents/issue-tracker.md` and `docs/agents/triage-labels.md` (A8). C1: `docs/agents/environments.md`. One PR, no code.
3. B1 to B4 in the script, in that order, as separate PRs stacked the way the script builds them. B2 and B3 come before the proposal flow in D2 can work. B5 is optional.
4. C2 in the script's prompts. C3 as a comment on Estimaj/js-crm#82.
5. Once B1 lands, run the dry run on the children of Estimaj/js-crm#74. Expect the queue to start at #86.

The cleanest way to build this plan is to dogfood the workflow it describes: publish this plan with `/mattpocock-skills:to-spec`, split it with `/mattpocock-skills:to-tickets`, and build it with the script.

## How we'll know it worked

- The next design session starts with `grill-with-docs` and names a spec. Today: 0 of 6.
- No "what is the script picking?" questions. Today: 2.
- Stacked runs start only after you say yes in chat, with the queue shown first.
- Bash calls blocked by the permission classifier, counted the same way as in the retro. Baseline today: about 114 of 786, 39 of them `./vendor/bin`.
- A dry run with an empty state directory matches a run with the existing one.

## Out of scope

- Other repos (evox-platform-guide, evo-notifications, Admin, project-management, Integration).
- Editing the plugin's skills.
- Allowlist changes beyond the `./vendor/bin` fix.
