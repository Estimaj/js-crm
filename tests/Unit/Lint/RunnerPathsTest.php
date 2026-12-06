<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * scripts/runner-paths.sh finds the runner's state folder and default build worktree from the repository,
 * not from the checkout's folder name. scripts/runner-lib.sh and scripts/implement-stack.sh both use it,
 * so they must agree on every path from every kind of checkout.
 */
final class RunnerPathsTest extends TestCase
{
    use RunnerSandbox;

    private string $main;

    protected function setUp(): void
    {
        $this->sandboxUp('runner-paths');
        $this->main = $this->tmp.'/js-crm';
        $this->makeRepo($this->main);
        // gh answers the one question runner_init asks.
        $this->fakeBin('gh', "echo o/r\n");
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    /** @return array{main: string, state: string, file: string, worktree: string} */
    private function paths(string $cwd): array
    {
        $p = $this->bash(
            "source {$this->repoRoot}/scripts/runner-paths.sh; runner_paths || exit 9; printf '%s\\n' \"\$MAIN_ROOT\" \"\$STATE_DIR\" \"\$STATE_FILE\" \"\$DEFAULT_WORKTREE\"",
            $cwd,
        );
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        [$main, $state, $file, $worktree] = explode("\n", trim($p->getOutput()));

        return ['main' => $main, 'state' => $state, 'file' => $file, 'worktree' => $worktree];
    }

    public function test_the_main_checkout_keeps_its_state_and_build_worktree_inside_itself(): void
    {
        $paths = $this->paths($this->main);

        $this->assertSame($this->main, $paths['main']);
        $this->assertSame($this->main.'/.runner', $paths['state']);
        $this->assertSame($this->main.'/.runner/state.tsv', $paths['file']);
        $this->assertSame($this->main.'/.claude/worktrees/runner', $paths['worktree']);
    }

    public function test_a_subfolder_of_the_main_checkout_gives_the_same_paths(): void
    {
        mkdir($this->main.'/app/deep', 0777, true);

        $this->assertSame($this->paths($this->main), $this->paths($this->main.'/app/deep'));
    }

    public function test_a_linked_worktree_outside_the_repo_folder_resolves_to_the_main_checkout(): void
    {
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $this->tmp.'/js-crm-feature');

        $this->assertSame($this->paths($this->main), $this->paths($this->tmp.'/js-crm-feature'));
    }

    public function test_a_worktree_nested_under_claude_worktrees_resolves_to_the_main_checkout(): void
    {
        // Desktop starts runs from worktrees like this one and deletes them later, so state keyed on
        // the toplevel would be lost with them.
        $nested = $this->main.'/.claude/worktrees/runner-state-in-repo';
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $nested);
        $this->assertSame($nested, $this->git($nested, 'rev-parse', '--show-toplevel'), 'precondition: the toplevel is the nested worktree');

        $paths = $this->paths($nested);

        $this->assertSame($this->main, $paths['main']);
        $this->assertSame($this->main.'/.runner', $paths['state']);
        $this->assertSame($this->main.'/.claude/worktrees/runner', $paths['worktree']);
    }

    public function test_a_subfolder_of_a_nested_worktree_resolves_to_the_main_checkout(): void
    {
        $nested = $this->main.'/.claude/worktrees/x';
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $nested);
        mkdir($nested.'/tests');

        $this->assertSame($this->main, $this->paths($nested.'/tests')['main']);
    }

    public function test_the_folder_name_of_the_checkout_does_not_matter(): void
    {
        $this->makeRepo($this->tmp.'/some-other-name');

        $paths = $this->paths($this->tmp.'/some-other-name');

        $this->assertSame($this->tmp.'/some-other-name/.runner', $paths['state']);
        $this->assertSame($this->tmp.'/some-other-name/.claude/worktrees/runner', $paths['worktree']);
    }

    public function test_a_repo_whose_git_directory_is_not_named_dot_git_falls_back_to_the_toplevel(): void
    {
        $sep = $this->tmp.'/separate';
        mkdir($sep);
        $this->git($sep, 'init', '-q', '-b', 'main', '--separate-git-dir', $this->tmp.'/elsewhere.git');

        $paths = $this->paths($sep);

        $this->assertSame($sep, $paths['main']);
        $this->assertSame($sep.'/.runner', $paths['state']);
        $this->assertSame($sep.'/.claude/worktrees/runner', $paths['worktree']);
    }

    public function test_sourcing_it_outside_a_repository_runs_nothing_and_resolving_there_fails_with_a_message(): void
    {
        mkdir($this->tmp.'/not-a-repo');

        $p = $this->bash("source {$this->repoRoot}/scripts/runner-paths.sh && echo sourced; runner_paths; echo \"status \$?\"", $this->tmp.'/not-a-repo');

        $this->assertSame("sourced\nstatus 1\n", $p->getOutput());
        $this->assertStringContainsString('not inside a git repository', $p->getErrorOutput());
    }

    public function test_runner_lib_and_implement_stack_agree_on_the_paths_from_every_kind_of_checkout(): void
    {
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $this->main.'/.claude/worktrees/session');
        $sep = $this->tmp.'/separate';
        mkdir($sep);
        $this->git($sep, 'init', '-q', '-b', 'main', '--separate-git-dir', $this->tmp.'/elsewhere.git');

        foreach ([$this->main, $this->main.'/.claude/worktrees/session', $sep] as $cwd) {
            $lib = $this->bash("source {$this->repoRoot}/scripts/runner-lib.sh; runner_init; printf '%s\\n' \"\$STATE_DIR\" \"\$STATE_FILE\"", $cwd);
            $stack = $this->bash("source {$this->repoRoot}/scripts/implement-stack.sh; resolve_paths; printf '%s\\n%s\\n%s\\n' \"\$STATE_DIR\" \"\$STATE_FILE\" \"\$WORKTREE\"", $cwd);

            $this->assertSame(0, $lib->getExitCode(), $lib->getErrorOutput());
            $this->assertSame(0, $stack->getExitCode(), $stack->getErrorOutput());
            $libLines = explode("\n", trim($lib->getOutput()));
            $stackLines = explode("\n", trim($stack->getOutput()));
            $this->assertSame($libLines, array_slice($stackLines, 0, 2), "state paths differ from $cwd");
            $this->assertSame($this->paths($cwd)['worktree'], $stackLines[2], "worktree differs from $cwd");
        }
    }

    public function test_the_worktree_flag_wins_over_the_default(): void
    {
        $p = $this->bash("source {$this->repoRoot}/scripts/implement-stack.sh; parse_args --worktree /elsewhere/build; resolve_paths; echo \"\$WORKTREE\"", $this->main);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("/elsewhere/build\n", $p->getOutput());
    }

    public function test_no_script_builds_a_path_from_the_checkouts_folder_name_any_more(): void
    {
        foreach (['runner-lib.sh', 'implement-stack.sh', 'runner-start.sh', 'runner-status.sh', 'runner-resolve.sh'] as $script) {
            $code = (string) file_get_contents($this->repoRoot.'/scripts/'.$script);
            $this->assertStringNotContainsString('basename "$root"', $code, $script);
            $this->assertStringNotContainsString('basename "$ROOT"', $code, $script);
        }
    }
}
