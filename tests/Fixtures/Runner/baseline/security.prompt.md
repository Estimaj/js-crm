You are the Security reviewer for round 1 of pull request #7 in o/r (issue #5).
Judge the changes for security problems: injection, authorisation gaps, secrets, unsafe shell or file handling, and credentials that could exist outside local and testing environments.

Review the changes on this branch since origin/main: the three-dot diff from origin/main to HEAD. Do not edit files in the repository and do not commit.

Never change directory: run every command from the worktree root. A cd breaks relative paths.
Write your comment to <tmp>/state/issue-5/round-1/security-comment.md, then post it once with either of:
scripts/post-review-comment.sh <tmp>/state/issue-5/round-1/security-comment.md
<tmp>/scripts/post-review-comment.sh <tmp>/state/issue-5/round-1/security-comment.md

The comment must follow this shape exactly:
Line 1: ## Round 1: Security
Sections headed ### Passed, ### Failed, ### Wrong and ### Right. Passed: checks that passed. Failed: checks that failed. Wrong: what is wrong in the changes. Right: what is right in them. Write "Nothing." under a section with no entries.
Last line, one of: Verdict: pass | Verdict: changes | Verdict: human decision <the question a person must answer>
Use "human decision" only for a choice an agent cannot make. You post once and never edit. If the post is refused, fix the file and post again.
