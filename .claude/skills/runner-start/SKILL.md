---
name: runner-start
description: Start the stacked implementation runner (scripts/implement-stack.sh) for a spec, a ticket or a list of tickets. Shows the queue and asks before the real run, because the run pushes branches and opens pull requests.
argument-hint: spec N | issue N | N,N,... [--max-rounds n] [--model name] [--effort level]
disable-model-invocation: true
---

# Start the implementation runner

Target: `$ARGUMENTS`

The runner stacks one branch and one pull request per ticket in this repository. A real run pushes branches and opens pull requests, so get a yes before it starts.

If no target is given, ask for one: a spec number, a ticket number, or several ticket numbers.

1. **Refuse if a run is going.** Run `scripts/runner-status.sh --running`. If it exits 0, stop. Tell the user a run is already going and point them to `/runner-status`.
2. **Resolve the target.** The target is the leading `spec N`, `issue N`, `N` or `N,N,...`. Any `--max-rounds`, `--model` or `--effort` after it are passed to the runner unchanged. Run `scripts/runner-resolve.sh <target>` and show its table. A bare number is a ticket when it has a `## Parent` section, and a spec when it does not.
3. **Pick the tickets.** Take the rows with status `queued`, `failed` or `interrupted`. Say which rows were left out and why: `stacked` and `closed` are done, `not-ready` has no `ready-for-agent` label, `no-parent` has no `## Parent` section, and `missing` is not an issue. If none are left, say so and stop. A `failed` ticket is retried from its branch, so if the user changed that branch by hand, they should check it first.
4. **Dry run.** Run `scripts/implement-stack.sh --dry-run --issues <list>` and show its plan. A line starting `skipping` names a ticket with an open blocker outside the run. Say that ticket will not run.
5. **Ask.** Use AskUserQuestion with the question "Start the runner for <list>?" and two options: "Start run" (pushes branches and opens <N> stacked PRs in this repository) and "Cancel". Do not start without a yes.
6. **Start it in the background.** Run `scripts/runner-start.sh --issues <list> [flags]` with `run_in_background: true`. First it fetches origin and moves the build worktree to `origin/main`, so the run starts from an up-to-date main; if the fetch fails, or the worktree has uncommitted changes, it stops and says why. The run keeps going after this turn, and its log is `.runner/run.log` in the main checkout. Tell the user it has started and that `/runner-status` shows progress. Do not poll it. The tool reports when the run exits.

If a run stops, because a ticket failed or the app or machine went away, run this skill again with the same target. The runner resumes where it stopped.

If `runner-start.sh` refuses because another run holds `.runner/run.lock`, or because old runner state from the earlier layout is still around (ADR 0009), tell the user what the message says and stop. Do not delete or move anything yourself.
