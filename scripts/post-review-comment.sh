#!/usr/bin/env bash
#
# The one call a reviewer has: post a new comment on the pull request under
# review. It runs `gh pr comment` with a body file and nothing else, so a
# reviewer cannot edit or delete a comment through it. Editing is left to the
# runner, which has its own call.
#
# Usage: REVIEW_REPO=<owner/name> REVIEW_PR=<number> scripts/post-review-comment.sh <body-file>
#
# The runner sets REVIEW_REPO and REVIEW_PR, so the reviewer chooses only the text.

set -euo pipefail

[ $# -eq 1 ] || { echo "usage: post-review-comment.sh <body-file>" >&2; exit 2; }
[ -s "$1" ] || { echo "error: body file is missing or empty: $1" >&2; exit 2; }
: "${REVIEW_REPO:?REVIEW_REPO is not set}"
: "${REVIEW_PR:?REVIEW_PR is not set}"

exec gh pr comment "$REVIEW_PR" --repo "$REVIEW_REPO" --body-file "$1"
