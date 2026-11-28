---
name: runner-status
description: Report the stacked implementation runner's state: whether it is running, what it is working on now, which tickets are stacked, failed or stopped, and the next step. Can include the tickets of one spec. Read-only. Use when the user asks for runner progress or status, or what has been stacked.
argument-hint: [spec N]
---

# Runner status

Run `scripts/runner-status.sh $ARGUMENTS` and show its output. Then add one or two sentences: what is happening now, and what the user should do next.

Do not start, stop or change anything. If the run is still going, say so and suggest checking again later. Do not poll.
