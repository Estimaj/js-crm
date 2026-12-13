<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * runner_sync_main, which scripts/runner-start.sh runs before a run: the build worktree moves to the current
 * origin/main, a missing worktree is left for implement-stack to create, and the start is refused when origin
 * cannot be fetched or the worktree has changes a checkout would carry along or lose.
 */
final class RunnerSyncMainTest extends TestCase
{
    use RunnerSandbox;

    private string $main;

    private string $worktree;

    protected function setUp(): void
    {
        $this->sandboxUp('runner-sync-main');
        $this->main = $this->tmp.'/js-crm';
        $this->makeRepo($this->main);
        $this->worktree = $this->main.'/.claude/worktrees/runner';
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    /** Runs runner_sync_main the way runner-start.sh reaches it: ROOT set, runner_paths run, from the checkout. */
    private function sync(): Process
    {
        $lib = $this->repoRoot.'/scripts/runner-lib.sh';

        return $this->bash(
            sprintf('source %s && ROOT=$(git rev-parse --show-toplevel) && runner_paths && runner_sync_main', escapeshellarg($lib)),
            $this->main,
        );
    }

    /** Adds one commit to main in the main checkout and returns its sha. */
    private function commitOnMain(string $file): string
    {
        file_put_contents($this->main.'/'.$file, $file);
        $this->git($this->main, 'add', '-A');
        $this->git($this->main, 'commit', '-q', '-m', $file);

        return $this->git($this->main, 'rev-parse', 'main');
    }

    public function test_a_worktree_on_an_old_commit_moves_to_origin_main(): void
    {
        $this->git($this->main, 'worktree', 'add', '--quiet', '--detach', $this->worktree, 'main');
        $newMain = $this->commitOnMain('next.txt');
        $this->assertNotSame($newMain, $this->git($this->worktree, 'rev-parse', 'HEAD'));

        $p = $this->sync();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame($newMain, $this->git($this->worktree, 'rev-parse', 'HEAD'));
    }

    public function test_a_worktree_on_a_feature_branch_moves_to_origin_main_and_keeps_the_branch(): void
    {
        $this->git($this->main, 'worktree', 'add', '--quiet', '-b', 'feat/old', $this->worktree, 'main');
        $oldFeature = $this->git($this->worktree, 'rev-parse', 'feat/old');
        $newMain = $this->commitOnMain('next.txt');

        $p = $this->sync();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame($newMain, $this->git($this->worktree, 'rev-parse', 'HEAD'));
        $this->assertSame($oldFeature, $this->git($this->main, 'rev-parse', 'feat/old'));
    }

    public function test_the_main_checkout_is_not_moved(): void
    {
        $this->git($this->main, 'worktree', 'add', '--quiet', '--detach', $this->worktree, 'main');
        $this->commitOnMain('next.txt');
        $mainBefore = $this->git($this->main, 'rev-parse', 'main');

        $this->sync();

        $this->assertSame($mainBefore, $this->git($this->main, 'rev-parse', 'main'));
    }

    public function test_no_worktree_yet_is_fine_and_nothing_is_created(): void
    {
        $p = $this->sync();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->worktree);
    }

    public function test_a_dirty_worktree_is_refused_and_left_as_it_is(): void
    {
        $this->git($this->main, 'worktree', 'add', '--quiet', '--detach', $this->worktree, 'main');
        $oldHead = $this->git($this->worktree, 'rev-parse', 'HEAD');
        $this->commitOnMain('next.txt');
        file_put_contents($this->worktree.'/leftover.txt', 'from a stopped run');

        $p = $this->sync();

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('uncommitted changes', $p->getErrorOutput());
        $this->assertSame($oldHead, $this->git($this->worktree, 'rev-parse', 'HEAD'));
        $this->assertFileExists($this->worktree.'/leftover.txt');
    }

    public function test_an_origin_that_cannot_be_fetched_refuses_the_start(): void
    {
        $this->git($this->main, 'worktree', 'add', '--quiet', '--detach', $this->worktree, 'main');
        $oldHead = $this->git($this->worktree, 'rev-parse', 'HEAD');
        $this->git($this->main, 'remote', 'set-url', 'origin', $this->tmp.'/no-such-remote');

        $p = $this->sync();

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('could not fetch origin', $p->getErrorOutput());
        $this->assertSame($oldHead, $this->git($this->worktree, 'rev-parse', 'HEAD'));
    }
}
