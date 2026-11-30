# Triage labels

The `triage` skill and the other engineering skills use five roles. Each role maps to a label with the same name. This repo uses the defaults, so every label string equals its role.

| Role            | Label             | Meaning                                                                                    |
| --------------- | ----------------- | ------------------------------------------------------------------------------------------ |
| needs-triage    | `needs-triage`    | New and not yet evaluated. Decide the next label or close it                               |
| needs-info      | `needs-info`      | Waiting on the reporter for details                                                        |
| ready-for-agent | `ready-for-agent` | Fully specified, ready for an AFK agent. Specs and tickets both carry it                   |
| ready-for-human | `ready-for-human` | Needs a person to implement, for example a design decision or access to an external system |
| wontfix         | `wontfix`         | Decided not to act on it. Close the issue with a comment saying why                        |

The stacked run picks only tickets, which have a `## Parent` section. See [`issue-tracker.md`](issue-tracker.md) for the ticket contract.

## The `failed` label

`scripts/implement-stack.sh` adds a sixth label, `failed`, to a ticket that did not pass its rounds or needs a human decision, and comments why. It is not a triage role. Create it once in the repository (`gh label create failed --repo Estimaj/js-crm`); without it the script only warns.

## The `needs-human-check` label

The script adds `needs-human-check` to a stacked pull request whose UI/UX check was `unverified`, and comments on the pull request with what a person must look at. Remove the label once someone has checked it. Create it once in the repository (`gh label create needs-human-check --repo Estimaj/js-crm`); without it the script only warns.
