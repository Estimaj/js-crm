<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs stack_issue() of scripts/implement-stack.sh end to end against a fake gh and a fake claude,
 * in a throwaway git repo with a bare origin.
 */
final class RoundDecisionTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/round-decision-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state/issue-5', 0777, true);
        mkdir($this->dir.'/repo');
        $this->git($this->dir, 'init', '-q', '--bare', '-b', 'main', $this->dir.'/origin.git');
        $this->git($this->dir.'/repo', 'init', '-q', '-b', 'main');
        $this->git($this->dir.'/repo', 'config', 'user.email', 't@t');
        $this->git($this->dir.'/repo', 'config', 'user.name', 't');
        $this->git($this->dir.'/repo', 'remote', 'add', 'origin', $this->dir.'/origin.git');
        file_put_contents($this->dir.'/repo/README.md', 'x');
        // The runner checks these for a base-branch filter on pull_request.
        mkdir($this->dir.'/repo/.github/workflows', 0777, true);
        file_put_contents($this->dir.'/repo/.github/workflows/lint.yml', "on:\n  pull_request:\n");
        file_put_contents($this->dir.'/repo/.github/workflows/tests.yml', "on:\n  pull_request:\n");
        $this->git($this->dir.'/repo', 'add', '-A');
        $this->git($this->dir.'/repo', 'commit', '-q', '-m', 'x');
        $this->git($this->dir.'/repo', 'push', '-q', 'origin', 'main');
        $this->git($this->dir.'/repo', 'fetch', '-q', 'origin');

        // CI is whatever FAKE_CI says. Comments and issue edits are recorded in calls.
        file_put_contents($this->dir.'/gh', <<<'SH'
#!/bin/sh
echo "$@" >> "$FAKE_DIR/calls"
case "$1 $2" in
  "pr list") ;;
  "pr create") echo "https://github.com/o/r/pull/7" ;;
  "pr comment") echo "https://github.com/o/r/pull/7#issuecomment-4242" ;;
  "pr checks")
    case "$*" in
      *"--json bucket,link"*) echo '[]' ;;
      *"--json name,bucket"*) printf 'Docs staleness\nLint\n' ;;
      *) echo "[{\"bucket\":\"$FAKE_CI\"}]" ;;
    esac ;;
  "issue view") echo "# Issue" ;;
  "issue comment") cat "$7" > "$FAKE_DIR/issue-comment.md" ;;
esac
exit 0
SH);
        // The code review writes no findings. A reviewer posts the verdict in FAKE_VERDICT_<NAME>, default pass.
        file_put_contents($this->dir.'/claude', <<<'SH'
#!/bin/bash
prompt="$2"
echo "claude $(pwd) :: $prompt" >> "$FAKE_DIR/claude-calls"
# FAKE_HANG makes the session run until the runner stops it, as a stalled API does.
[ -z "${FAKE_HANG:-}" ] || exec sleep 60
case "$prompt" in
  /mattpocock-skills:implement*)
    # A real implement attempt commits its work. The script stops when there is no commit to open a PR for.
    # With FAKE_NO_RETRY_COMMIT set, a retry (its prompt carries feedback) changes nothing.
    if [ -z "${FAKE_NO_RETRY_COMMIT:-}" ] || ! grep -q 'This is attempt' <<<"$prompt"; then
      # FAKE_UI_ATTEMPTS and FAKE_TEST_ATTEMPTS name the attempts that change a UI file or only a test file.
      attempt=$(grep -oE 'This is attempt [0-9]+' <<<"$prompt" | grep -oE '[0-9]+' || echo 1)
      dest="work-$RANDOM.txt"
      case " ${FAKE_UI_ATTEMPTS:-} " in *" $attempt "*) mkdir -p resources/views; dest="resources/views/v$RANDOM.blade.php" ;; esac
      case " ${FAKE_TEST_ATTEMPTS:-} " in *" $attempt "*) mkdir -p tests; dest="tests/t$RANDOM.php" ;; esac
      echo "$RANDOM" > "$dest"
      git add -A && git commit -q -m "implement"
    fi
    ;;
esac
if [ -n "${REVIEW_URL_FILE:-}" ]; then
  body="${REVIEW_URL_FILE%-url}.md"
  key=$(basename "$REVIEW_URL_FILE" -comment-url)
  # FAKE_SILENT_<NAME>_ROUND=<n> makes that reviewer post nothing in round n.
  silent="FAKE_SILENT_$(echo "$key" | tr a-z A-Z)_ROUND"
  if [ -n "${!silent:-}" ] && [[ "$REVIEW_HEADING" == "## Round ${!silent}:"* ]]; then exit 0; fi
  var="FAKE_VERDICT_$(echo "$key" | tr a-z A-Z)"
  # FAKE_VERDICT_<NAME>_ROUND_<n> overrides the verdict for round n.
  round=$(sed -E 's/^## Round ([0-9]+):.*/\1/' <<<"$REVIEW_HEADING")
  rvar="${var}_ROUND_$round"
  verdict="${!rvar:-${!var:-pass}}"
  # The UI/UX reviewer writes its recipe where the prompt says.
  recipe=$(grep -oE 'write a recipe to [^ ]+' <<<"$prompt" | awk '{ print $5 }' || true)
  [ -z "$recipe" ] || echo "recipe of round $round" > "$recipe"
  printf '%s\n\n### Passed\nNothing.\n\nVerdict: %s\n' "$REVIEW_HEADING" "$verdict" > "$body"
  echo "https://github.com/o/r/pull/7#issuecomment-$RANDOM" > "$REVIEW_URL_FILE"
else
  out=$(printf '%s' "$prompt" | grep -oE 'write its findings to [^ ]+' | awk '{ print $5 }')
  [ -z "$out" ] || echo '[]' > "$out"
fi
SH);
        chmod($this->dir.'/gh', 0755);
        chmod($this->dir.'/claude', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    private function git(string $cwd, string ...$args): void
    {
        (new Process(['git', ...$args], $cwd, $this->gitEnv($cwd)))->mustRun();
    }

    /**
     * Git hooks export GIT_DIR and friends. Pin git to the throwaway repo, or to nothing for the bare one.
     *
     * @return array<string, string|false>
     */
    private function gitEnv(string $cwd): array
    {
        return ['GIT_DIR' => false, 'GIT_WORK_TREE' => false, 'GIT_INDEX_FILE' => false, 'HOME' => $this->dir];
    }

    /**
     * @param  array<string, string>  $env
     */
    private function runStack(string $ci, int $maxRounds, array $env = []): Process
    {
        $script = realpath(__DIR__.'/../../../scripts/implement-stack.sh');
        $snippet = "source $script; STATE_DIR={$this->dir}/state; STATE_FILE=\$STATE_DIR/state.tsv; touch \$STATE_FILE; "
            ."WORKTREE={$this->dir}/repo; REPO=o/r; MAX_ROUNDS=$maxRounds; "
            .'REVIEWERS_FILE=$(dirname '.$script.')/reviewers.json; '
            // A fake clock that only the short sleeps move, so a wait for CI takes no real time. The UI/UX
            // session's wall-clock watchdog sleeps in long steps and really sleeps, or it would stop the session at once.
            .'FAKE_NOW=0; clock_now() { echo "$FAKE_NOW"; }; '
            .'sleep() { if [ "${1:-0}" -lt 100 ]; then FAKE_NOW=$((FAKE_NOW + $1)); else command sleep "$1"; fi; }; '
            .'stack_issue 5 "A ticket" feat/issue-5-a-ticket main';
        $p = new Process(['bash', '-c', $snippet], $this->dir.'/repo', [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
            'FAKE_CI' => $ci,
            'HOME' => $this->dir,
        ] + $env + $this->gitEnv($this->dir));
        $p->run();

        return $p;
    }

    private function calls(): string
    {
        return (string) @file_get_contents($this->dir.'/calls');
    }

    private function state(): string
    {
        return (string) @file_get_contents($this->dir.'/state/state.tsv');
    }

    public function test_a_round_with_green_ci_and_every_verdict_pass_stacks_the_ticket(): void
    {
        $p = $this->runStack('pass', 3);

        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $this->assertStringContainsString("\tstacked\t", $this->state());
        $this->assertStringNotContainsString('--add-label failed', $this->calls());
    }

    public function test_a_human_decision_fails_the_ticket_at_once_and_stops_the_stack(): void
    {
        $p = $this->runStack('pass', 3, ['FAKE_VERDICT_SECURITY' => 'human decision Is the testing login allowed in staging?']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('issue edit 5 --repo o/r --add-label failed', $this->calls());
        $comment = (string) file_get_contents($this->dir.'/issue-comment.md');
        $this->assertStringContainsString('round 1', $comment);
        $this->assertStringContainsString('Security', $comment);
        $this->assertStringContainsString('Is the testing login allowed in staging?', $comment);
        $this->assertStringContainsString("\tfailed\t", $this->state());
        $this->assertStringNotContainsString("\tstacked\t", $this->state());
        // No second round: the implementer ran once.
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-2/start-comment-id');
    }

    public function test_a_human_decision_fails_the_round_even_when_ci_is_red(): void
    {
        $p = $this->runStack('fail', 3, ['FAKE_VERDICT_SPEC' => 'human decision Which salon?']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('--add-label failed', $this->calls());
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-2/start-comment-id');
    }

    public function test_changes_from_a_reviewer_start_another_attempt_with_their_comments_for_the_implementer(): void
    {
        $p = $this->runStack('pass', 2, ['FAKE_VERDICT_STANDARDS' => 'changes']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertFileExists($this->dir.'/state/issue-5/round-2/start-comment-id');
        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/implement-2.prompt.md');
        $this->assertStringContainsString('reviewer-comments.md', $prompt);
        $this->assertStringContainsString('Verdict: changes', (string) file_get_contents($this->dir.'/state/issue-5/round-1/reviewer-comments.md'));
    }

    public function test_the_implement_prompt_leaves_the_full_suite_and_the_nested_review_to_ci_and_the_runner(): void
    {
        $this->runStack('pass', 1);

        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/implement-1.prompt.md');
        $this->assertStringContainsString('Do not run the full test suite', $prompt);
        $this->assertStringContainsString('Do not call the code-review skill', $prompt);
    }

    public function test_the_uiux_check_runs_even_when_ci_is_red(): void
    {
        $p = $this->runStack('fail', 1, ['FAKE_UI_ATTEMPTS' => '1']);

        $this->assertNotSame(0, $p->getExitCode());
        $round = $this->dir.'/state/issue-5/round-1';
        $this->assertFileExists($round.'/uiux-comment.md');
        $this->assertStringNotContainsString('skipped, CI is', (string) file_get_contents($round.'/browser-check'));
    }

    public function test_red_ci_sends_its_log_to_the_next_attempt(): void
    {
        $this->runStack('fail', 2);

        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/implement-2.prompt.md');
        $this->assertStringContainsString('CI is fail', $prompt);
        $this->assertStringContainsString('ci-1.log', $prompt);
    }

    /**
     * Runs one function of the runner with the same fakes, in the round folder of issue 5.
     */
    private function snippet(string $code): Process
    {
        $script = realpath(__DIR__.'/../../../scripts/implement-stack.sh');
        if (! is_dir($this->dir.'/state/issue-5/round-1')) {
            mkdir($this->dir.'/state/issue-5/round-1', 0777, true);
        }
        $p = new Process(['bash', '-c', "source $script; STATE_DIR={$this->dir}/state; REPO=o/r; $code"], $this->dir.'/state/issue-5/round-1', [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
        ]);
        $p->run();

        return $p;
    }

    private function reviewers(string $rows): string
    {
        file_put_contents($this->dir.'/reviewers.tsv', $rows);

        return $this->dir.'/reviewers.tsv';
    }

    public function test_an_unverified_uiux_check_passes_the_round(): void
    {
        $tsv = $this->reviewers("Standards\tpass\turl\nUI/UX\tunverified Does the offer dialog fit?\turl\n");

        $this->assertSame("pass\n", $this->snippet("decide_round pass 0 $tsv")->getOutput());
    }

    public function test_an_unverified_verdict_from_another_reviewer_does_not_pass_and_asks_for_no_fix(): void
    {
        $tsv = $this->reviewers("Standards\tunverified Could not read it\turl\nUI/UX\tpass\turl\n");

        $this->assertSame("retry\n", $this->snippet("decide_round pass 0 $tsv")->getOutput());
        $this->assertSame("0\n", $this->snippet("retry_needs_fix pass 0 $tsv")->getOutput());
        $this->assertSame("Standards (unverified Could not read it)\n", $this->snippet("not_passing_reviewers $tsv")->getOutput());
    }

    public function test_only_failed_ci_findings_or_changes_ask_the_implementer_for_a_fix(): void
    {
        $missing = $this->reviewers("Standards\tpass\turl\nSpec\tno comment\t(see log)\n");

        $this->assertSame("0\n", $this->snippet("retry_needs_fix pass 0 $missing")->getOutput());
        $this->assertSame("1\n", $this->snippet("retry_needs_fix fail 0 $missing")->getOutput());
        $this->assertSame("1\n", $this->snippet("retry_needs_fix pass 2 $missing")->getOutput());
        $changes = $this->reviewers("Standards\tchanges\turl\nSpec\tno comment\t(see log)\n");
        $this->assertSame("1\n", $this->snippet("retry_needs_fix pass 0 $changes")->getOutput());
    }

    public function test_a_reviewer_that_posts_no_comment_is_reviewed_again_without_a_new_attempt(): void
    {
        $p = $this->runStack('pass', 3, ['FAKE_SILENT_SPEC_ROUND' => '1', 'FAKE_NO_RETRY_COMMIT' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $this->assertStringContainsString("\tstacked\t", $this->state());
        $this->assertStringContainsString('Spec'."\tno comment", (string) file_get_contents($this->dir.'/state/issue-5/round-1/reviewers.tsv'));
        $this->assertFileExists($this->dir.'/state/issue-5/round-2/start-comment-id');
        // The implementer was not asked again: it had nothing to fix.
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/implement-2.prompt.md');
        $this->assertStringContainsString('the same code is reviewed again', $p->getOutput());
        $this->assertStringNotContainsString('--add-label failed', $this->calls());
    }

    public function test_an_unverified_check_labels_the_pull_request_and_says_what_to_check(): void
    {
        $tsv = $this->reviewers("Standards\tpass\turl\nUI/UX\tunverified Does the offer dialog fit at phone width?\thttps://github.com/o/r/pull/7#issuecomment-1\n");
        $p = $this->snippet("flag_unverified 5 https://github.com/o/r/pull/7 $tsv {$this->dir}/state/issue-5/round-1");

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('pr edit 7 --repo o/r --add-label needs-human-check', $this->calls());
        $this->assertStringContainsString('pr comment 7 --repo o/r --body-file', $this->calls());
        $body = (string) file_get_contents($this->dir.'/state/issue-5/round-1/needs-check-comment.md');
        $this->assertStringContainsString('## Needs a person to check', $body);
        $this->assertStringContainsString('- UI/UX: Does the offer dialog fit at phone width? ([review](https://github.com/o/r/pull/7#issuecomment-1))', $body);
        $this->assertStringContainsString('#5 needs a person to check', $p->getOutput());
    }

    public function test_a_round_with_nothing_unverified_adds_no_label(): void
    {
        $tsv = $this->reviewers("Standards\tpass\turl\nUI/UX\tpass\turl\n");
        $this->snippet("flag_unverified 5 https://github.com/o/r/pull/7 $tsv {$this->dir}/state/issue-5/round-1");

        $this->assertSame('', $this->calls());
    }

    public function test_missing_glossary_terms_go_to_the_parent_spec(): void
    {
        $round = $this->dir.'/state/issue-5/round-1';
        $this->snippet(':');
        file_put_contents($round.'/issue-standards.md', "# A ticket\n\n## Parent\n\nPart of #249\n\n## What to build\n\nSee #12.\n");
        file_put_contents($round.'/standards-comment.md', "## Round 1: Standards\n\n### Passed\nx\n\n### Glossary\n- Linked expense (Despesa associada): the Expense an Obligation creates.\n\n### Right\nx\n\nVerdict: pass\n");
        $p = $this->snippet("send_glossary_followup 5 https://github.com/o/r/pull/7 $round");

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('issue comment 249 --repo o/r --body-file', $this->calls());
        $comment = (string) file_get_contents($this->dir.'/issue-comment.md');
        $this->assertStringContainsString('## Glossary terms to add or update (from #5)', $comment);
        $this->assertStringContainsString('- Linked expense (Despesa associada): the Expense an Obligation creates.', $comment);
        $this->assertStringNotContainsString('### Right', $comment);
    }

    public function test_glossary_terms_of_a_ticket_with_no_parent_go_to_the_ticket(): void
    {
        $round = $this->dir.'/state/issue-5/round-1';
        $this->snippet(':');
        file_put_contents($round.'/issue-standards.md', "# A ticket\n\nNo parent.\n");
        file_put_contents($round.'/standards-comment.md', "## Round 1: Standards\n\n### Glossary\n- Term: meaning.\n\nVerdict: pass\n");
        $this->snippet("send_glossary_followup 5 https://github.com/o/r/pull/7 $round");

        $this->assertStringContainsString('issue comment 5 --repo o/r', $this->calls());
    }

    public function test_a_glossary_section_that_says_nothing_sends_no_follow_up(): void
    {
        $round = $this->dir.'/state/issue-5/round-1';
        $this->snippet(':');
        file_put_contents($round.'/issue-standards.md', "## Parent\n\nPart of #249\n");
        file_put_contents($round.'/standards-comment.md', "## Round 1: Standards\n\n### Glossary\nNothing.\n\nVerdict: pass\n");
        $this->snippet("send_glossary_followup 5 https://github.com/o/r/pull/7 $round");

        $this->assertSame('', $this->calls());
    }

    public function test_the_uiux_reviewer_is_pointed_at_the_issue_text_and_told_gh_is_unavailable(): void
    {
        $p = $this->snippet('reviewer_focus UIUX 5 /round/issue.md /round/parent.md');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('/round/issue.md', $p->getOutput());
        $this->assertStringContainsString('issue #5', $p->getOutput());
        $this->assertStringContainsString('gh command is not available', $p->getOutput());
    }

    public function test_a_human_decision_still_fails_the_round_when_the_uiux_check_is_unverified(): void
    {
        $tsv = $this->reviewers("Security\thuman decision Which salon?\turl\nUI/UX\tunverified Does the offer dialog fit?\turl\n");

        $this->assertSame("human\n", $this->snippet("decide_round pass 0 $tsv")->getOutput());
    }

    public function test_a_retry_that_makes_no_commit_fails_the_ticket_without_another_review(): void
    {
        $p = $this->runStack('pass', 3, ['FAKE_VERDICT_STANDARDS' => 'changes', 'FAKE_NO_RETRY_COMMIT' => '1']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('issue edit 5 --repo o/r --add-label failed', $this->calls());
        $this->assertStringContainsString("\tfailed\t", $this->state());
        $comment = (string) file_get_contents($this->dir.'/issue-comment.md');
        $this->assertStringContainsString('round 1', $comment);
        $this->assertStringContainsString('made no commit for attempt 2', $comment);
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-2/start-comment-id');
    }

    public function test_a_ticket_that_uses_all_its_rounds_fails_with_the_round_and_the_reason(): void
    {
        $p = $this->runStack('fail', 2);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('issue edit 5 --repo o/r --add-label failed', $this->calls());
        $comment = (string) file_get_contents($this->dir.'/issue-comment.md');
        $this->assertStringContainsString('round 2', $comment);
        $this->assertStringContainsString('last of 2', $comment);
        $this->assertStringContainsString('CI: fail', $comment);
        $this->assertStringContainsString("\tfailed\t", $this->state());
        $this->assertFileExists($this->dir.'/state/issue-5/round-2/start-comment-id');
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-3/start-comment-id');
    }

    public function test_ci_that_stays_pending_fails_the_ticket_and_names_the_pull_request_and_the_pending_checks(): void
    {
        $p = $this->runStack('pending', 3);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('issue edit 5 --repo o/r --add-label failed', $this->calls());
        $comment = (string) file_get_contents($this->dir.'/issue-comment.md');
        $this->assertStringContainsString('round 1', $comment);
        $this->assertStringContainsString('CI on https://github.com/o/r/pull/7 was still pending after 10 minutes', $comment);
        $this->assertStringContainsString("- Docs staleness\n- Lint\n", $comment);
        $this->assertStringContainsString('still pending after 10 minutes', $p->getErrorOutput());
        $this->assertStringContainsString("\tfailed\thttps://github.com/o/r/pull/7", $this->state());
        $this->assertStringNotContainsString("\tstacked\t", $this->state());
        // The round still finished: its index says CI timed out. No second round started.
        $this->assertStringContainsString('CI: timeout', (string) file_get_contents($this->dir.'/state/issue-5/round-1/index.md'));
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-2/start-comment-id');
    }

    public function test_a_ticket_that_failed_on_pending_ci_resumes_from_its_branch_when_the_script_runs_again(): void
    {
        $this->assertNotSame(0, $this->runStack('pending', 3)->getExitCode());

        $p = $this->runStack('pass', 3);

        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $this->assertStringContainsString("\tstacked\t", $this->state());
        // The implementer ran once: the second run reviewed the branch it already had.
        $this->assertSame(1, substr_count((string) file_get_contents($this->dir.'/claude-calls'), ':: /mattpocock-skills:implement'));
    }

    public function test_a_round_that_changes_only_tests_reuses_the_uiux_verdict_and_a_later_round_gets_the_handover(): void
    {
        $p = $this->runStack('pass', 4, [
            'FAKE_UI_ATTEMPTS' => '1 3',
            'FAKE_TEST_ATTEMPTS' => '2',
            'FAKE_VERDICT_STANDARDS_ROUND_1' => 'changes',
            'FAKE_VERDICT_STANDARDS_ROUND_2' => 'changes',
        ]);

        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $state = $this->dir.'/state/issue-5';
        $calls = (string) file_get_contents($this->dir.'/claude-calls');

        // Round one behaves as before: the reviewer runs, posts and writes the recipe.
        $this->assertStringContainsString('You are the UI/UX reviewer for round 1', $calls);
        $this->assertFileExists($state.'/round-1/uiux-comment.md');
        $this->assertFileExists($state.'/round-1/uiux-recipe.md');
        $this->assertStringContainsString('write a recipe to '.$state.'/round-1/uiux-recipe.md', $calls);
        $this->assertStringNotContainsString('Your comment from round', $this->promptOf($state.'/round-1/uiux.prompt.md'));

        // Round two touched only tests: no UI/UX session, no new comment, the verdict reused and said so.
        $this->assertStringNotContainsString('You are the UI/UX reviewer for round 2', $calls);
        $this->assertStringNotContainsString('planning the UI/UX check for round 2', $calls);
        $this->assertFileDoesNotExist($state.'/round-2/uiux-comment.md');
        $this->assertFileDoesNotExist($state.'/round-2/uiux-comment-url');
        $index = (string) file_get_contents($state.'/round-2/index.md');
        $this->assertStringContainsString('UI/UX: pass', $index);
        $this->assertStringContainsString('reused from round 1', $index);
        $this->assertStringContainsString('skipped, no UI path changed since round 1', $index);

        // Round three changed a UI file: the reviewer runs with the comment, the recipe and the new files.
        $this->assertStringContainsString('You are the UI/UX reviewer for round 3', $calls);
        $prompt = $this->promptOf($state.'/round-3/uiux.prompt.md');
        $this->assertStringContainsString($state.'/round-1/uiux-comment.md', $prompt);
        $this->assertStringContainsString($state.'/round-1/uiux-recipe.md', $prompt);
        $this->assertStringContainsString('Re-check only two things', $prompt);
        $this->assertStringContainsString('resources/views/', $prompt);
        $this->assertStringNotContainsString('reused from round', (string) file_get_contents($state.'/round-3/index.md'));
    }

    /**
     * Runs run_claude with the fake claude and prints its exit code. It is called on the left of `||`,
     * as implement calls it: `set -e` is off inside it then, in the watchdog too.
     */
    private function runClaude(string $setup, int $limit): Process
    {
        return $this->snippet(
            $setup.' WORKTREE='.$this->dir.'/repo; MODEL=m; EFFORT=; printf x > "$STATE_DIR/prompt"; status=0; '
            .'run_claude 00000000-0000-4000-8000-000000000001 name "$STATE_DIR/prompt" "$STATE_DIR/session.log" '.$limit.' || status=$?; '
            .'echo "$status"'
        );
    }

    public function test_a_session_that_ends_before_its_limit_is_never_reported_as_timed_out(): void
    {
        // When the session ends, run_claude kills the watchdog's sleep and then the watchdog. A busy machine can run
        // the watchdog in between: this kill_tree makes it wait there, so the watchdog always does.
        $slowKill = 'kill_tree() { local child; for child in $(pgrep -P "$1" 2>/dev/null || true); do kill_tree "$child"; done; sleep 0.5; kill "$1" 2>/dev/null || true; };';

        $p = $this->runClaude($slowKill, 2700);

        $this->assertSame("0\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertStringNotContainsString('wall-clock limit', (string) file_get_contents($this->dir.'/state/session.log'));
    }

    public function test_a_session_that_runs_past_its_limit_is_stopped_and_reported_as_timed_out(): void
    {
        $start = time();

        $p = $this->runClaude('export FAKE_HANG=1;', 1);

        $this->assertSame("124\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertLessThan(30, time() - $start, 'the hanging session was not stopped');
        $this->assertStringContainsString('wall-clock limit', (string) file_get_contents($this->dir.'/state/session.log'));
    }

    private function promptOf(string $file): string
    {
        return (string) @file_get_contents($file);
    }
}
