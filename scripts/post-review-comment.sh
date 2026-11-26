#!/usr/bin/env bash
#
# The one call a reviewer has: post a new comment on the pull request under
# review. It runs `gh pr comment` with a body file and nothing else, so a
# reviewer cannot edit or delete a comment through it. Editing is left to the
# runner, which has its own call.
#
# Usage: REVIEW_REPO=<owner/name> REVIEW_PR=<number> REVIEW_BODY_DIR=<folder> \
#        REVIEW_HEADING=<first line> REVIEW_URL_FILE=<file> \
#        scripts/post-review-comment.sh <body-file>
#
# The runner sets the target, the folder and the rules, so the reviewer chooses only the text:
#   REVIEW_REPO      owner/name of the repository
#   REVIEW_PR        pull request number
#   REVIEW_BODY_DIR  the folder the body file must sit in, directly. A body in
#                    another folder, in a subfolder or behind a symbolic link is refused.
#   REVIEW_HEADING   the exact first line, for example "## Round 1: Standards"
#   REVIEW_URL_FILE  where the posted comment's URL is written. It also makes the
#                    reviewer post once: a second call refuses when the file exists.
#
#   REVIEW_EXTRA_SECTIONS  optional, one section title per line (for example
#                   "Pages left out"). The body needs each as a heading too.
#
# The body must have the sections Passed, Failed, Wrong and Right, and its last
# line must be one of: "Verdict: pass", "Verdict: changes", or
# "Verdict: human decision" followed by the question a person must answer.
#
# The reviewers' allow-list needs a wildcard for the body file's path, which
# changes every round. These checks are what keep the call to one comment.

set -euo pipefail

fail() { echo "error: $*" >&2; exit 2; }

[ $# -eq 1 ] || fail "usage: post-review-comment.sh <body-file>"
: "${REVIEW_REPO:?REVIEW_REPO is not set}"
: "${REVIEW_PR:?REVIEW_PR is not set}"
: "${REVIEW_BODY_DIR:?REVIEW_BODY_DIR is not set}"
: "${REVIEW_HEADING:?REVIEW_HEADING is not set}"
: "${REVIEW_URL_FILE:?REVIEW_URL_FILE is not set}"
[ -s "$1" ] || fail "body file is missing or empty: $1"
[ ! -L "$1" ] || fail "the body file must not be a symbolic link: $1"

# Both folders are resolved, so ".." and links to folders cannot move the body.
body_dir=$(cd "$(dirname "$1")" && pwd -P) || fail "the body file's folder does not exist: $1"
want_dir=$(cd "$REVIEW_BODY_DIR" && pwd -P) || fail "REVIEW_BODY_DIR does not exist: $REVIEW_BODY_DIR"
[ "$body_dir" = "$want_dir" ] || fail "the body file must sit directly in $REVIEW_BODY_DIR: $1"

[ ! -e "$REVIEW_URL_FILE" ] || fail "this reviewer has already posted its comment; reviewers post once and never edit"

[ "$(head -n 1 "$1")" = "$REVIEW_HEADING" ] || fail "the first line must be exactly: $REVIEW_HEADING"
for section in Passed Failed Wrong Right; do
    grep -qE "^#{2,4} $section\$" "$1" || fail "the comment needs a section headed \"### $section\" (## to #### all count)"
done
while IFS= read -r section; do
    [ -n "$section" ] || continue
    grep -qxE "#{2,4} $section" "$1" || fail "the comment needs a section headed \"### $section\" (## to #### all count)"
done <<<"${REVIEW_EXTRA_SECTIONS:-}"
last=$(awk 'NF { line = $0 } END { print line }' "$1")
case "$last" in
    "Verdict: pass" | "Verdict: changes") ;;
    "Verdict: human decision "?*) ;;
    *) fail "the last line must be \"Verdict: pass\", \"Verdict: changes\" or \"Verdict: human decision <question>\"" ;;
esac

url=$(gh pr comment "$REVIEW_PR" --repo "$REVIEW_REPO" --body-file "$1")
printf '%s\n' "$url" >"$REVIEW_URL_FILE"
echo "$url"
