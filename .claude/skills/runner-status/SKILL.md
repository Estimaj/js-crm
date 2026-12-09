---
name: runner-status
description: Report the stacked implementation runner's state: whether it is running, what step it is on now, which tickets are failed or stopped, and the next step. Stacked tickets are left out unless a spec is given. Can include the tickets of one spec. Read-only.
argument-hint: [spec N]
disable-model-invocation: true
---

# Runner status

Run `scripts/runner-status.sh $ARGUMENTS` and show its output. Then add one or two sentences: what is happening now, and what the user should do next.

Do not start, stop or change anything. The report includes the run lock when one is held or stale. A stale lock is taken over by the next run, so do not remove it. If the run is still going, say so and suggest checking again later. Do not poll.
