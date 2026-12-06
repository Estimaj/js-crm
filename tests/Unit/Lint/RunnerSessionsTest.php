<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * Every Claude session the runner starts (implement, code review, the other reviewers and the UI/UX planning
 * session) must be allowed to write into the state folder, because the review cannot write into .git. The
 * state folder is now <main>/.runner, found from the repository, so each session gets `--add-dir <that path>`.
 */
final class RunnerSessionsTest extends TestCase
{
    use RunnerSandbox;

    private string $main;

    protected function setUp(): void
    {
        $this->sandboxUp('runner-sessions');
        $this->main = $this->tmp.'/js-crm';
        $this->makeRepo($this->main);
        $this->fakeBin('claude', <<<'SH'
n=$(ls "$FAKE_DIR" | grep -c '^args-')
printf '%s\n' "$@" > "$FAKE_DIR/args-$n"
SH);
        $this->fakeBin('gh', "exit 0\n");
        $this->fakeBin('php', "echo '[]'\n");
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    /** Resolves the paths from the repository, as main() does, then runs $code. */
    private function session(string $code): Process
    {
        $p = $this->bash(
            "source {$this->repoRoot}/scripts/implement-stack.sh; resolve_paths; WORKTREE={$this->main}; REPO=o/r; "
            ."MODEL=claude-haiku-5-5; EFFORT=; load_reviewers {$this->repoRoot}; mkdir -p \"\$STATE_DIR\"; $code",
            $this->main,
            ['FAKE_DIR' => $this->tmp],
        );
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());

        return $p;
    }

    /** @return list<string> the value after each --add-dir of every session the fake claude saw */
    private function addDirs(): array
    {
        $values = [];
        foreach (glob($this->tmp.'/args-*') ?: [] as $file) {
            $args = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $i = array_search('--add-dir', $args, true);
            $values[] = $i === false ? '' : ($args[$i + 1] ?? '');
        }

        return $values;
    }

    public function test_an_implement_or_code_review_session_is_given_the_state_folder(): void
    {
        $this->session('printf prompt > "$STATE_DIR/prompt"; run_claude 00000000-0000-4000-8000-000000000001 name "$STATE_DIR/prompt" "$STATE_DIR/log"');

        $this->assertSame([$this->main.'/.runner'], $this->addDirs());
    }

    public function test_a_reviewer_session_is_given_the_state_folder(): void
    {
        $this->session('run_reviewer 5 7 1 main Standards');

        $this->assertSame([$this->main.'/.runner'], $this->addDirs());
    }

    public function test_the_ui_ux_planning_session_is_given_the_state_folder(): void
    {
        $this->session('run_uiux_plan 5 7 1 main');

        $this->assertSame([$this->main.'/.runner'], $this->addDirs());
    }

    public function test_the_state_folder_is_the_same_from_a_nested_worktree_that_desktop_later_deletes(): void
    {
        $nested = $this->main.'/.claude/worktrees/session';
        $this->git($this->main, 'worktree', 'add', '-q', '--detach', $nested);
        $p = $this->bash(
            "source {$this->repoRoot}/scripts/implement-stack.sh; resolve_paths; WORKTREE={$this->main}; REPO=o/r; MODEL=m; EFFORT=; "
            .'mkdir -p "$STATE_DIR"; printf prompt > "$STATE_DIR/prompt"; run_claude 00000000-0000-4000-8000-000000000003 name "$STATE_DIR/prompt" "$STATE_DIR/log"',
            $nested,
            ['FAKE_DIR' => $this->tmp],
        );

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame([$this->main.'/.runner'], $this->addDirs());
        $this->assertDirectoryDoesNotExist($nested.'/.runner');
    }
}
