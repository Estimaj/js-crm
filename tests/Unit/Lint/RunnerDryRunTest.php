<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * A plain `scripts/implement-stack.sh --dry-run` only reads. It makes no `.runner/` folder, no state file,
 * no lock and no build worktree, and a missing state file does not stop it. (`git fetch` updates refs
 * inside `.git`, which is not runner state.) The runs here use a throwaway repository and a fake gh.
 */
final class RunnerDryRunTest extends TestCase
{
    use RunnerSandbox;

    private string $main;

    protected function setUp(): void
    {
        $this->sandboxUp('runner-dry-run');
        $this->main = $this->tmp.'/js-crm';
        $this->makeRepo($this->main);
        mkdir($this->main.'/scripts');
        copy($this->repoRoot.'/scripts/reviewers.json', $this->main.'/scripts/reviewers.json');
        $this->fakeBin('claude', "exit 0\n");
        $this->fakeBin('gh', <<<'SH'
echo "$@" >> "$FAKE_DIR/gh-calls"
case "$1 $2" in
  "auth status") exit 0 ;;
  "repo view") echo o/r ;;
  "issue list") [ -n "$FAKE_EMPTY_QUEUE" ] || printf '5\tA ticket\n6\tSecond ticket\n' ;;
  "issue view")
    case "$*" in
      *"--json blockedBy"*) ;;
      *"--json title"*) echo "A ticket" ;;
      *) echo OPEN ;;
    esac ;;
  "pr view") echo OPEN ;;
  *) echo "unexpected gh call: $*" >> "$FAKE_DIR/gh-unexpected" ;;
esac
SH);
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    private function stack(string $cwd, string ...$args): Process
    {
        $quoted = implode(' ', array_map('escapeshellarg', $args));

        return $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh $quoted", $cwd, [
            'FAKE_DIR' => $this->tmp,
            'FAKE_EMPTY_QUEUE' => '',
        ]);
    }

    private function assertNothingCreated(string $root): void
    {
        $this->assertDirectoryDoesNotExist($root.'/.runner');
        $this->assertDirectoryDoesNotExist($root.'/.claude');
        $this->assertFileDoesNotExist($root.'/.runner/state.tsv');
    }

    public function test_a_plain_dry_run_prints_the_plan_and_creates_nothing(): void
    {
        $p = $this->stack($this->main, '--dry-run');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('plan (root: main, stack tip: none)', $p->getOutput());
        $this->assertStringContainsString('#5', $p->getOutput());
        $this->assertStringContainsString('feat/issue-5-a-ticket', $p->getOutput());
        $this->assertNothingCreated($this->main);
        $this->assertFileDoesNotExist($this->tmp.'/gh-unexpected');
        // No build worktree was added: only the main one is listed.
        $this->assertCount(1, array_filter(explode("\n", $this->git($this->main, 'worktree', 'list', '--porcelain')), fn ($l) => str_starts_with($l, 'worktree ')));
    }

    public function test_a_plain_dry_run_from_a_linked_worktree_creates_nothing_in_either_checkout(): void
    {
        $nested = $this->main.'/.claude/worktrees/session';
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $nested);
        mkdir($nested.'/scripts');
        copy($this->repoRoot.'/scripts/reviewers.json', $nested.'/scripts/reviewers.json');

        $p = $this->stack($nested, '--dry-run');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
        $this->assertDirectoryDoesNotExist($nested.'/.runner');
        $this->assertDirectoryDoesNotExist($this->main.'/.claude/worktrees/runner');
    }

    public function test_a_plain_dry_run_with_an_empty_queue_succeeds_and_creates_nothing(): void
    {
        $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh --dry-run", $this->main, ['FAKE_DIR' => $this->tmp, 'FAKE_EMPTY_QUEUE' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('nothing to stack', $p->getOutput());
        $this->assertNothingCreated($this->main);
    }

    public function test_a_plain_dry_run_reads_an_existing_state_file_and_leaves_it_alone(): void
    {
        mkdir($this->main.'/.runner');
        $row = "4\tfeat/issue-4-first\tstacked\thttps://github.com/o/r/pull/4\n";
        file_put_contents($this->main.'/.runner/state.tsv', $row);

        $p = $this->stack($this->main, '--dry-run');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('stack tip: feat/issue-4-first', $p->getOutput());
        $this->assertSame($row, file_get_contents($this->main.'/.runner/state.tsv'));
        $this->assertSame(['state.tsv'], array_values(array_diff((array) scandir($this->main.'/.runner'), ['.', '..'])));
    }

    public function test_help_creates_nothing(): void
    {
        $p = $this->stack($this->main, '--help');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('Usage: scripts/implement-stack.sh', $p->getOutput());
        $this->assertNothingCreated($this->main);
    }

    public function test_stacked_issues_and_tip_branch_print_nothing_and_succeed_without_a_state_file(): void
    {
        $p = $this->bash(
            "source {$this->repoRoot}/scripts/implement-stack.sh; REPO=o/r; STATE_FILE={$this->tmp}/no-such/state.tsv; "
            .'set -e; stacked_issues; echo "stacked_issues $?"; tip_branch; echo "tip_branch $?"',
            $this->tmp,
            ['FAKE_DIR' => $this->tmp],
        );

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("stacked_issues 0\ntip_branch 0\n", $p->getOutput());
        $this->assertFileDoesNotExist($this->tmp.'/gh-calls');
    }

    public function test_stacked_issues_and_tip_branch_still_read_a_state_file_that_exists(): void
    {
        file_put_contents($this->tmp.'/state.tsv', "4\tfeat/issue-4-first\tstacked\thttps://github.com/o/r/pull/4\n5\tfeat/issue-5-second\tin_progress\t\n");

        $p = $this->bash(
            "source {$this->repoRoot}/scripts/implement-stack.sh; REPO=o/r; STATE_FILE={$this->tmp}/state.tsv; stacked_issues; echo; tip_branch",
            $this->tmp,
            ['FAKE_DIR' => $this->tmp],
        );

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("4\n\nfeat/issue-4-first", $p->getOutput());
    }
}
