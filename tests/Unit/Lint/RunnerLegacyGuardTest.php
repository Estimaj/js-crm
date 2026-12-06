<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * Before ADR 0009 the runner kept its state in a sibling folder named after the checkout and built in a sibling
 * worktree. Those leftovers would be silently ignored now, so a real run, the UI/UX replay and runner-start refuse
 * to go on while one with rows exists, and runner-status, runner-resolve and a plain --dry-run only warn.
 * Every test builds its own parent folder, so none of them depends on the machine it runs on.
 */
final class RunnerLegacyGuardTest extends TestCase
{
    use RunnerSandbox;

    private string $parent;

    private string $main;

    protected function setUp(): void
    {
        $this->sandboxUp('runner-legacy');
        $this->parent = $this->tmp.'/work';
        $this->main = $this->parent.'/js-crm';
        $this->makeRepo($this->main);
        mkdir($this->main.'/scripts');
        copy($this->repoRoot.'/scripts/reviewers.json', $this->main.'/scripts/reviewers.json');
        $this->fakeBin('claude', "exit 0\n");
        $this->fakeBin('gh', <<<'SH'
case "$1 $2" in
  "auth status") exit 0 ;;
  "repo view") echo o/r ;;
  "issue list")
    case "$*" in
      *"--json number,title,state,labels,body"*) printf '%s\n' '[{"number":5,"title":"A ticket","state":"OPEN","labels":[{"name":"ready-for-agent"}],"body":"## Parent\n#1"}]' ;;
    esac ;;
  "issue view") echo "A ticket" ;;
  "pr list") ;;
esac
SH);
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    private function oldFolder(string $name, string $rows): string
    {
        $dir = $this->parent.'/'.$name;
        mkdir($dir);
        if ($rows !== '') {
            file_put_contents($dir.'/state.tsv', $rows);
        }

        return $dir;
    }

    private function script(string $name, string ...$args): Process
    {
        $quoted = implode(' ', array_map('escapeshellarg', $args));

        return $this->bash("bash {$this->repoRoot}/scripts/$name $quoted", $this->main);
    }

    private const ROWS = "4\tfeat/issue-4-x\tstacked\thttps://github.com/o/r/pull/4\n";

    public function test_a_real_run_refuses_while_an_old_state_folder_with_rows_exists(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);

        $p = $this->script('implement-stack.sh');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString($old, $p->getErrorOutput());
        $this->assertStringContainsString('1 row', $p->getErrorOutput());
        $this->assertStringContainsString('docs/adr/0009', $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner', 'the refusal came before anything was written');
    }

    public function test_a_folder_of_a_checkout_with_a_longer_name_counts_when_it_starts_with_the_main_checkouts_name(): void
    {
        $old = $this->oldFolder('js-crm-runner-main-implement-stack', self::ROWS);

        $p = $this->script('implement-stack.sh');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString($old, $p->getErrorOutput());
    }

    public function test_the_ui_ux_replay_refuses_too(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);

        $p = $this->script('implement-stack.sh', '--uiux-dry-run', '5');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString($old, $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
        $this->assertDirectoryDoesNotExist($this->main.'/.claude');
    }

    public function test_a_dry_run_together_with_the_ui_ux_replay_refuses_too(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);

        $p = $this->script('implement-stack.sh', '--dry-run', '--uiux-dry-run', '5');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString("error: old runner state in $old", $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
        $this->assertDirectoryDoesNotExist($this->main.'/.claude');
    }

    public function test_runner_start_refuses_before_it_creates_a_folder_or_a_log(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);

        $p = $this->script('runner-start.sh', '--issues', '5');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString($old, $p->getErrorOutput());
        $this->assertStringContainsString('docs/adr/0009', $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
    }

    public function test_a_plain_dry_run_warns_and_goes_on(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);

        $p = $this->script('implement-stack.sh', '--dry-run');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('warning', $p->getErrorOutput());
        $this->assertStringContainsString($old, $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
    }

    public function test_runner_status_and_runner_resolve_warn_and_go_on(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);

        $status = $this->script('runner-status.sh');
        $resolve = $this->script('runner-resolve.sh', 'issue', '5');

        $this->assertSame(0, $status->getExitCode(), $status->getErrorOutput());
        $this->assertStringContainsString('Runner:', $status->getOutput());
        $this->assertStringContainsString($old, $status->getErrorOutput());
        $this->assertSame(0, $resolve->getExitCode(), $resolve->getErrorOutput());
        $this->assertStringContainsString("5\tqueued", $resolve->getOutput());
        $this->assertStringContainsString($old, $resolve->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
    }

    public function test_an_old_folder_with_no_rows_is_only_a_warning_even_for_a_real_run(): void
    {
        $this->oldFolder('js-crm-implement-stack', '');
        $this->oldFolder('js-crm-runner-implement-stack', "\n");

        $p = $this->script('implement-stack.sh');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('warning', $p->getErrorOutput());
        $this->assertStringContainsString('js-crm-implement-stack', $p->getErrorOutput());
        $this->assertStringContainsString('nothing to stack', $p->getOutput());
    }

    public function test_another_repos_folder_is_ignored(): void
    {
        $this->oldFolder('other-app-implement-stack', "9\tfeat/issue-9-y\tstacked\thttps://github.com/x/y/pull/9\n");

        $p = $this->script('implement-stack.sh');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('other-app', $p->getErrorOutput());
        $this->assertStringNotContainsString('docs/adr/0009', $p->getErrorOutput());
    }

    public function test_a_folder_with_another_name_counts_when_a_row_holds_a_pull_request_of_this_repo(): void
    {
        $old = $this->oldFolder('my-copy-implement-stack', self::ROWS);

        $p = $this->script('implement-stack.sh');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString($old, $p->getErrorOutput());
    }

    public function test_a_stack_worktree_outside_claude_worktrees_is_flagged(): void
    {
        $old = $this->parent.'/js-crm-stack';
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $old);

        $p = $this->script('implement-stack.sh');

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString($old, $p->getErrorOutput());
        $this->assertStringContainsString('docs/adr/0009', $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.runner');
    }

    public function test_worktrees_under_claude_worktrees_and_other_names_are_not_flagged(): void
    {
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $this->main.'/.claude/worktrees/runner');
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $this->main.'/.claude/worktrees/held-stack');
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $this->parent.'/js-crm-feature');

        $p = $this->script('implement-stack.sh');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('docs/adr/0009', $p->getErrorOutput());
        $this->assertStringNotContainsString('warning', $p->getErrorOutput());
    }

    public function test_a_checkout_without_any_leftovers_gets_no_message_from_status(): void
    {
        $p = $this->script('runner-status.sh');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('', $p->getErrorOutput());
    }

    public function test_the_guard_looks_at_the_main_checkouts_siblings_even_from_a_nested_worktree(): void
    {
        $old = $this->oldFolder('js-crm-implement-stack', self::ROWS);
        $nested = $this->main.'/.claude/worktrees/session';
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $nested);

        $p = $this->bash("bash {$this->repoRoot}/scripts/runner-status.sh", $nested);

        $this->assertStringContainsString($old, $p->getErrorOutput());
    }
}
