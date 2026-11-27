#!/usr/bin/env bash
#
# The one call a reviewer has: post a new comment on the pull request under
# review. It runs `gh pr comment` with a body file and nothing else, so a
# reviewer cannot edit or delete a comment through it. Editing is left to the
# runner, which has its own call.
#
# Usage: REVIEW_REPO=<owner/name> REVIEW_PR=<number> REVIEW_BODY_DIR=<folder> \
#        scripts/post-review-comment.sh <body-file>
#
# The runner sets the target and the folder, so the reviewer chooses only the text:
#   REVIEW_REPO      owner/name of the repository
#   REVIEW_PR        pull request number
#   REVIEW_BODY_DIR  the folder the body file must sit in, directly. A body in
#                    another folder, in a subfolder or behind a symbolic link is refused.
#
# The reviewers' allow-list needs a wildcard for the body file's path, which
# changes every round. These checks are what keep the call to one comment.

set -euo pipefail

fail() { echo "error: $*" >&2; exit 2; }

[ $# -eq 1 ] || fail "usage: post-review-comment.sh <body-file>"
: "${REVIEW_REPO:?REVIEW_REPO is not set}"
: "${REVIEW_PR:?REVIEW_PR is not set}"
: "${REVIEW_BODY_DIR:?REVIEW_BODY_DIR is not set}"
[ -s "$1" ] || fail "body file is missing or empty: $1"
[ ! -L "$1" ] || fail "the body file must not be a symbolic link: $1"

# Both folders are resolved, so ".." and links to folders cannot move the body.
body_dir=$(cd "$(dirname "$1")" && pwd -P) || fail "the body file's folder does not exist: $1"
want_dir=$(cd "$REVIEW_BODY_DIR" && pwd -P) || fail "REVIEW_BODY_DIR does not exist: $REVIEW_BODY_DIR"
[ "$body_dir" = "$want_dir" ] || fail "the body file must sit directly in $REVIEW_BODY_DIR: $1"

exec gh pr comment "$REVIEW_PR" --repo "$REVIEW_REPO" --body-file "$1"
