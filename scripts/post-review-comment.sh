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
#   REVIEW_SCREENSHOT_DIR  optional, set for the UI/UX reviewer when the app ran: the
#                   folder the browser test wrote its screenshots to. Each *-desktop.png
#                   and *-phone.png in it (the sign-in check's files excluded) is
#                   attached to the comment with `gh pr comment --attach`, so it shows
#                   inline. An image over 10 MB is left out and the posted comment
#                   names it. The file the reviewer wrote is not changed, and nothing
#                   is committed or added to the pull request body.
#
#   REVIEW_DRY_RUN_DIR  optional, set by the runner's UI/UX dry run: a folder. Every
#                   check above still runs, but nothing reaches GitHub. The comment
#                   body, with the note about large images if there is one, is written
#                   to <folder>/comment.md and each image it would have attached is
#                   copied to <folder>/attachments/. REVIEW_URL_FILE gets the path of
#                   comment.md, so the reviewer still posts once.
#
# The body must have the sections Passed, Failed, Wrong and Right, and its last
# line must be one of: "Verdict: pass", "Verdict: changes", "Verdict: unverified"
# followed by what a person must check, or "Verdict: human decision" followed by
# the question a person must answer. Only the UI/UX reviewer (a heading that ends
# in ": UI/UX") may post "unverified": the other reviewers read code, which they
# can always see. The UI/UX comment also needs a "Records created" section (its text
# may be "Nothing."), and an "unverified" verdict from it needs a "What I tried" section.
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
# True when the section has at least one non-blank line before the next heading.
section_has_text() { # title file
    awk -v title="$1" '
        /^(##|###|####) / { inside = ($0 == "## " title || $0 == "### " title || $0 == "#### " title); next }
        inside && NF && $0 !~ /^Verdict: / { found = 1 }
        END { exit found ? 0 : 1 }
    ' "$2"
}
uiux=0
case "$REVIEW_HEADING" in *": UI/UX") uiux=1 ;; esac
if [ "$uiux" -eq 1 ]; then
    section_has_text "Records created" "$1" || fail "the UI/UX comment needs a \"### Records created\" section with an entry for each record you created or edited, or \"Nothing.\""
fi
last=$(awk 'NF { line = $0 } END { print line }' "$1")
case "$last" in
    "Verdict: pass" | "Verdict: changes") ;;
    "Verdict: human decision "?*) ;;
    "Verdict: unverified "?*)
        [ "$uiux" -eq 1 ] || fail "only the UI/UX reviewer may give the verdict unverified; use pass, changes or human decision"
        section_has_text "What I tried" "$1" || fail "a UI/UX unverified verdict needs a \"### What I tried\" section covering your UI and database attempts"
        ;;
    *) fail "the last line must be \"Verdict: pass\", \"Verdict: changes\", \"Verdict: unverified <what a person must check>\" or \"Verdict: human decision <question>\"" ;;
esac

body=$1
attach=()
if [ -n "${REVIEW_SCREENSHOT_DIR:-}" ] && [ -d "$REVIEW_SCREENSHOT_DIR" ]; then
    max_bytes=$((10 * 1024 * 1024))
    skipped=""
    for image in "$REVIEW_SCREENSHOT_DIR"/*-desktop.png "$REVIEW_SCREENSHOT_DIR"/*-phone.png; do
        [ -f "$image" ] || continue
        case "$(basename "$image")" in sign-in-*) continue ;; esac
        if [ "$(wc -c <"$image" | tr -d ' ')" -gt "$max_bytes" ]; then
            skipped="$skipped- $(basename "$image")"$'\n'
        else
            attach+=(--attach "$image")
        fi
    done
    if [ -n "$skipped" ]; then
        # The note goes above the verdict line, which stays last.
        body=$(mktemp)
        trap 'rm -f "$body"' EXIT
        NOTE="Not attached, over 10 MB:"$'\n'"$skipped" awk '
            { lines[NR] = $0; if (NF) last = NR }
            END { for (i = 1; i <= NR; i++) { if (i == last) printf "%s\n", ENVIRON["NOTE"]; print lines[i] } }
        ' "$1" >"$body"
    fi
fi

if [ -n "${REVIEW_DRY_RUN_DIR:-}" ]; then
    rm -rf "$REVIEW_DRY_RUN_DIR/attachments"
    mkdir -p "$REVIEW_DRY_RUN_DIR/attachments"
    cp "$body" "$REVIEW_DRY_RUN_DIR/comment.md"
    for image in ${attach[@]+"${attach[@]}"}; do
        [ "$image" = --attach ] || cp "$image" "$REVIEW_DRY_RUN_DIR/attachments/"
    done
    printf '%s\n' "$REVIEW_DRY_RUN_DIR/comment.md" >"$REVIEW_URL_FILE"
    echo "dry run: the comment is in $REVIEW_DRY_RUN_DIR/comment.md and was not posted"
    exit 0
fi

# ${attach[@]+...} keeps an empty array from failing under set -u on old bash.
url=$(gh pr comment "$REVIEW_PR" --repo "$REVIEW_REPO" --body-file "$body" ${attach[@]+"${attach[@]}"})
printf '%s\n' "$url" >"$REVIEW_URL_FILE"
echo "$url"
