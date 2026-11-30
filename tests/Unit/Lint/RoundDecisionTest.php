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
case "$prompt" in
  /mattpocock-skills:implement*)
    # A real implement attempt commits its work. The script stops when there is no commit to open a PR for.
    # With FAKE_NO_RETRY_COMMIT set, a retry (its prompt carries feedback) changes nothing.
    if [ -z "${FAKE_NO_RETRY_COMMIT:-}" ] || ! grep -q 'This is attempt' <<<"$prompt"; then
      echo "$RANDOM" > "work-$RANDOM.txt"
      git add -A && git commit -q -m "implement"
    fi
    ;;
esac
if [ -n "${REVIEW_URL_FILE:-}" ]; then
  body="${REVIEW_URL_FILE%-url}.md"
  key=$(basename "$REVIEW_URL_FILE" -comment-url)
  var="FAKE_VERDICT_$(echo "$key" | tr a-z A-Z)"
  verdict="${!var:-pass}"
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
            .'sleep() { :; }; stack_issue 5 "A ticket" feat/issue-5-a-ticket main';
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

    public function test_red_ci_sends_its_log_to_the_next_attempt(): void
    {
        $this->runStack('fail', 2);

        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/implement-2.prompt.md');
        $this->assertStringContainsString('CI is fail', $prompt);
        $this->assertStringContainsString('ci-1.log', $prompt);
    }

    public function test_an_unverified_check_does_not_stop_the_ticket_and_the_index_names_it(): void
    {
        $p = $this->runStack('pass', 3, ['FAKE_VERDICT_STANDARDS' => 'unverified Does the offer dialog fit at phone width?']);

        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $this->assertStringContainsString("\tstacked\t", $this->state());
        $this->assertStringNotContainsString('--add-label failed', $this->calls());
        $this->assertStringContainsString('#5 needs a person to check (Standards): Does the offer dialog fit at phone width?', $p->getOutput());
        $this->assertStringContainsString(
            'Standards: unverified Does the offer dialog fit at phone width?',
            (string) file_get_contents($this->dir.'/state/issue-5/round-1/index.md'),
        );
    }

    public function test_a_human_decision_still_fails_the_ticket_when_another_check_is_unverified(): void
    {
        $p = $this->runStack('pass', 3, [
            'FAKE_VERDICT_STANDARDS' => 'unverified Does the offer dialog fit at phone width?',
            'FAKE_VERDICT_SECURITY' => 'human decision Which salon?',
        ]);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('issue edit 5 --repo o/r --add-label failed', $this->calls());
        $this->assertStringNotContainsString("\tstacked\t", $this->state());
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
}
