<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * scripts/sync-main.sh, which runs when a Claude Code session starts: the main checkout's main is
 * fast-forwarded to origin/main, and nothing uncommitted or unpushed is ever lost.
 */
final class SyncMainTest extends TestCase
{
    use RunnerSandbox;

    private string $origin;

    private string $checkout;

    protected function setUp(): void
    {
        $this->sandboxUp('sync-main');
        $this->origin = $this->tmp.'/origin';
        $this->checkout = $this->tmp.'/js-crm';
        $this->makeRepo($this->origin);
        $this->git($this->tmp, 'clone', '-q', $this->origin, $this->checkout);
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    /**
     * Runs the script the way the hook does, for a session started in $projectDir.
     *
     * @param  array<string, string>  $env
     */
    private function sync(?string $projectDir = null, array $env = []): Process
    {
        $p = $this->bash(
            'bash '.escapeshellarg($this->repoRoot.'/scripts/sync-main.sh'),
            $this->tmp,
            ['CLAUDE_PROJECT_DIR' => $projectDir ?? $this->checkout] + $env,
        );
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());

        return $p;
    }

    /** Adds one commit on origin's main, as a merged pull request would, and returns its sha. */
    private function commitOnOrigin(string $file): string
    {
        file_put_contents($this->origin.'/'.$file, "from origin\n");
        $this->git($this->origin, 'add', '-A');
        $this->git($this->origin, 'commit', '-q', '-m', $file);

        return $this->git($this->origin, 'rev-parse', 'main');
    }

    private function mainSha(): string
    {
        return $this->git($this->checkout, 'rev-parse', 'main');
    }

    public function test_a_clean_main_that_is_behind_is_fast_forwarded(): void
    {
        $new = $this->commitOnOrigin('next.txt');

        $p = $this->sync();

        $this->assertSame($new, $this->mainSha());
        $this->assertFileExists($this->checkout.'/next.txt');
        $this->assertStringContainsString('moved forward 1 commit(s)', $p->getOutput());
    }

    public function test_a_current_main_says_nothing(): void
    {
        $this->assertSame('', $this->sync()->getOutput());
    }

    public function test_an_uncommitted_file_that_would_be_overwritten_is_kept_and_reported(): void
    {
        $old = $this->mainSha();
        $this->commitOnOrigin('next.txt');
        file_put_contents($this->checkout.'/next.txt', 'mine');

        $p = $this->sync();

        $this->assertSame($old, $this->mainSha());
        $this->assertStringEqualsFile($this->checkout.'/next.txt', 'mine');
        $this->assertStringContainsString('NOT updated', $p->getOutput());
        $this->assertStringContainsString('next.txt', $p->getOutput());
    }

    public function test_an_unrelated_uncommitted_file_does_not_stop_the_update(): void
    {
        $new = $this->commitOnOrigin('next.txt');
        file_put_contents($this->checkout.'/notes.txt', 'mine');

        $this->sync();

        $this->assertSame($new, $this->mainSha());
        $this->assertStringEqualsFile($this->checkout.'/notes.txt', 'mine');
    }

    public function test_a_main_with_its_own_commits_is_left_alone(): void
    {
        file_put_contents($this->checkout.'/mine.txt', 'mine');
        $this->git($this->checkout, 'add', '-A');
        $this->git($this->checkout, 'commit', '-q', '-m', 'mine');
        $mine = $this->mainSha();
        $this->commitOnOrigin('next.txt');

        $p = $this->sync();

        $this->assertSame($mine, $this->mainSha());
        $this->assertStringContainsString('NOT updated', $p->getOutput());
    }

    public function test_on_another_branch_only_main_moves(): void
    {
        $this->git($this->checkout, 'checkout', '-q', '-b', 'feature');
        $feature = $this->git($this->checkout, 'rev-parse', 'feature');
        $new = $this->commitOnOrigin('next.txt');

        $this->sync();

        $this->assertSame($new, $this->mainSha());
        $this->assertSame('feature', $this->git($this->checkout, 'branch', '--show-current'));
        $this->assertSame($feature, $this->git($this->checkout, 'rev-parse', 'HEAD'));
    }

    public function test_a_session_in_a_worktree_updates_the_main_checkout(): void
    {
        $worktree = $this->checkout.'/.claude/worktrees/session';
        $this->git($this->checkout, 'worktree', 'add', '--quiet', '-b', 'side', $worktree, 'main');
        $side = $this->git($worktree, 'rev-parse', 'HEAD');
        $new = $this->commitOnOrigin('next.txt');

        $this->sync($worktree);

        $this->assertSame($new, $this->mainSha());
        $this->assertSame($side, $this->git($worktree, 'rev-parse', 'HEAD'));
    }

    public function test_an_origin_that_cannot_be_fetched_is_reported(): void
    {
        $this->git($this->checkout, 'remote', 'set-url', 'origin', $this->tmp.'/no-such-remote');

        $this->assertStringContainsString('could not fetch origin', $this->sync()->getOutput());
    }

    public function test_a_changed_lock_file_is_named(): void
    {
        $this->commitOnOrigin('composer.lock');

        $this->assertStringContainsString("composer.lock\n", $this->sync()->getOutput());
    }

    public function test_main_is_not_moved_while_a_stacked_run_holds_the_lock(): void
    {
        $old = $this->mainSha();
        $this->commitOnOrigin('next.txt');
        mkdir($this->checkout.'/.runner/run.lock', 0777, true);
        file_put_contents($this->checkout.'/.runner/run.lock/pid', (string) getmypid());

        $p = $this->sync();

        $this->assertSame($old, $this->mainSha());
        $this->assertSame('', $p->getOutput());
    }

    public function test_an_ignored_file_that_would_be_overwritten_is_kept(): void
    {
        $old = $this->mainSha();
        $this->commitOnOrigin('local.txt');
        file_put_contents($this->checkout.'/.git/info/exclude', "local.txt\n", FILE_APPEND);
        file_put_contents($this->checkout.'/local.txt', 'mine');

        $p = $this->sync();

        $this->assertSame($old, $this->mainSha());
        $this->assertStringEqualsFile($this->checkout.'/local.txt', 'mine');
        $this->assertStringContainsString('NOT updated', $p->getOutput());
    }

    public function test_nothing_is_stashed_when_git_is_set_to_stash_on_merge(): void
    {
        $this->commitOnOrigin('next.txt');
        $this->sync();
        $old = $this->mainSha();
        $this->commitOnOrigin('next.txt.more');
        file_put_contents($this->origin.'/next.txt', "changed on origin\n");
        $this->git($this->origin, 'commit', '-q', '-am', 'change next.txt');
        $this->git($this->checkout, 'config', 'merge.autostash', 'true');
        file_put_contents($this->checkout.'/next.txt', 'mine');

        $p = $this->sync();

        $this->assertSame($old, $this->mainSha());
        $this->assertStringEqualsFile($this->checkout.'/next.txt', 'mine');
        $this->assertSame('', $this->git($this->checkout, 'stash', 'list'));
        $this->assertStringContainsString('NOT updated', $p->getOutput());
    }

    /** The pre-commit docs agent starts a session of its own, while git is still writing the commit. */
    public function test_nothing_moves_for_a_session_started_inside_a_git_command(): void
    {
        $old = $this->mainSha();
        $this->commitOnOrigin('next.txt');

        $p = $this->sync(env: ['GIT_INDEX_FILE' => $this->checkout.'/.git/index']);

        $this->assertSame($old, $this->mainSha());
        $this->assertSame('', $p->getOutput());
    }

    public function test_the_session_start_hook_runs_this_script(): void
    {
        $settings = json_decode((string) file_get_contents($this->repoRoot.'/.claude/settings.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('bash "$CLAUDE_PROJECT_DIR/scripts/sync-main.sh"', $settings['hooks']['SessionStart'][0]['hooks'][0]['command']);
        $this->assertFileExists($this->repoRoot.'/scripts/sync-main.sh');
    }
}
