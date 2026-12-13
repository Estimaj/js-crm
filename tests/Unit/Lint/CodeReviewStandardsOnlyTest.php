<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * Runs review() of scripts/implement-stack.sh against a fake GitHub CLI and a fake claude, and checks what a run
 * produces: the prompt, which asks for the Standards axis only, and that the runner itself makes no gh call and
 * writes no ticket or parent file for the pass, and that the session is started with gh denied. Whether the pass
 * obeys its prompt is not tested: the fake claude runs nothing.
 */
final class CodeReviewStandardsOnlyTest extends TestCase
{
    use RunnerSandbox;

    protected function setUp(): void
    {
        $this->sandboxUp('code-review-standards');
        mkdir($this->tmp.'/state');
        mkdir($this->tmp.'/issues');
        // The review reads its findings from the file it is told to write, or from the final message.
        $this->fakeBin('claude', <<<'SH'
printf '%s\n' "$@" > "$FAKE_DIR/args"
printf 'BEGIN_FINDINGS\n[]\nEND_FINDINGS\n'
SH);
        // gh serves issues from $FAKE_DIR/issues/<number>.json and logs every call, so a fetch shows up.
        $this->fakeBin('gh', <<<'SH'
echo "$@" >> "$FAKE_DIR/gh-calls"
case "$1 $2" in
  "issue view")
    file="$FAKE_DIR/issues/$3.json"
    [ -f "$file" ] || exit 1
    while [ $# -gt 0 ]; do [ "$1" = --jq ] && filter=$2; shift; done
    jq -r "$filter" "$file" ;;
  *) exit 1 ;;
esac
SH);
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    private function review(): Process
    {
        $script = $this->repoRoot.'/scripts/implement-stack.sh';
        $p = $this->bash("source $script; STATE_DIR={$this->tmp}/state; WORKTREE={$this->tmp}; REPO=o/r; "
            .'ISSUES_OVERRIDE=; load_reviewers '.$this->repoRoot.'; review 5 main 1', $this->tmp, ['FAKE_DIR' => $this->tmp]);
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());

        return $p;
    }

    private function issue(int $number, string $title, string $body): void
    {
        file_put_contents($this->tmp."/issues/$number.json", json_encode(['title' => $title, 'body' => $body], JSON_THROW_ON_ERROR));
    }

    private function folder(): string
    {
        return $this->tmp.'/state/issue-5';
    }

    private function prompt(): string
    {
        return (string) file_get_contents($this->folder().'/review-1.prompt.md');
    }

    public function test_the_review_asks_for_the_standards_axis_only(): void
    {
        $this->issue(5, 'The ticket', "## Parent\n\nPart of #9\n");

        $this->review();
        $prompt = $this->prompt();

        $this->assertStringContainsString('/mattpocock-skills:code-review origin/main', $prompt);
        $this->assertStringContainsString('Run the Standards axis only.', $prompt);
        $this->assertStringContainsString('Do not look for a spec', $prompt);
        $this->assertStringContainsString('do not run a Spec sub-agent', $prompt);
        $this->assertStringContainsString('do not run gh', $prompt);
        $this->assertStringContainsString('{"axis": "standards"', $prompt);
        $this->assertStringNotContainsString('"axis": "spec"', $prompt);
        // The findings file the runner reads stays as it was.
        $this->assertStringContainsString("write its findings to {$this->folder()}/review-1.json as a raw JSON array", $prompt);
        $this->assertStringContainsString('BEGIN_FINDINGS', $prompt);
    }

    public function test_the_review_session_is_denied_gh(): void
    {
        $this->review();

        $args = explode("\n", (string) file_get_contents($this->tmp.'/args'));
        $denied = array_slice($args, (int) array_search('--disallowedTools', $args, true) + 1);
        $denied = array_slice($denied, 0, (int) array_search('--allowedTools', $denied, true));

        $this->assertContains('Bash(gh:*)', $denied);
        // The push and pull request denials stay.
        $this->assertContains('Bash(git push:*)', $denied);
        $this->assertContains('Bash(gh pr merge:*)', $denied);
    }

    public function test_the_runner_makes_no_gh_call_and_writes_no_ticket_or_parent_file_for_the_pass(): void
    {
        $this->issue(5, 'The ticket', "## Parent\n\nPart of #9\n");
        $this->issue(9, 'The parent spec', 'Stories.');

        $this->review();

        $this->assertFileDoesNotExist($this->folder().'/issue-code-review.md');
        $this->assertFileDoesNotExist($this->folder().'/parent-code-review.md');
        $calls = is_file($this->tmp.'/gh-calls') ? (string) file_get_contents($this->tmp.'/gh-calls') : '';
        $this->assertSame('', $calls);
        $this->assertFileExists($this->tmp.'/args');
        $this->assertFileExists($this->folder().'/review-1.json');
    }
}
