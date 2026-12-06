<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * The runner's state (`.runner/`) and its build worktree (`.claude/worktrees/runner`) now sit inside the
 * repository folder, so every tool that walks the repository has to skip them. A fresh clone and CI have no
 * `.git/info/exclude`, so the entries must be in the tracked files, and these tests read only those.
 */
final class RunnerIgnoreEntriesTest extends TestCase
{
    use RunnerSandbox;

    protected function setUp(): void
    {
        $this->sandboxUp('runner-ignore');
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->repoRoot.'/'.$file);
    }

    public function test_gitignore_ignores_the_state_folder_and_the_build_worktrees(): void
    {
        $lines = array_map('trim', explode("\n", $this->read('.gitignore')));

        $this->assertContains('/.runner/', $lines);
        $this->assertContains('/.claude/worktrees/', $lines);
    }

    public function test_git_ignores_those_paths_with_only_the_tracked_gitignore_to_go_on(): void
    {
        $repo = $this->tmp.'/clone';
        $this->makeRepo($repo);
        copy($this->repoRoot.'/.gitignore', $repo.'/.gitignore');
        // Skills under .claude are tracked and must stay visible.
        mkdir($repo.'/.claude/skills/runner-start', 0777, true);

        foreach (['.runner/state.tsv', '.runner/run.lock/pid', '.claude/worktrees/runner/app/Models/User.php', '.claude/worktrees/session-a/x'] as $path) {
            $p = $this->bash('git check-ignore -q '.escapeshellarg($path), $repo);
            $this->assertSame(0, $p->getExitCode(), "$path should be ignored");
        }
        $p = $this->bash('git check-ignore -q .claude/skills/runner-start/SKILL.md', $repo);
        $this->assertSame(1, $p->getExitCode(), 'the tracked skills are not ignored');
    }

    public function test_eslint_skips_the_state_folder_and_the_build_worktrees(): void
    {
        $this->assertMatchesRegularExpression('/ignores:\s*\[[^\]]*\'\.claude\/worktrees\/\*\*\'[^\]]*\'\.runner\/\*\*\'/', $this->read('eslint.config.js'));
    }

    public function test_the_quality_generator_does_not_walk_the_state_folder_or_the_claude_folder(): void
    {
        preg_match('/const SKIPPED_DIRS = \[(.*?)\];/', $this->read('scripts/generate-quality.php'), $m);

        $this->assertNotEmpty($m, 'SKIPPED_DIRS was not found');
        $this->assertContains('.claude', array_map(fn ($d) => trim($d, " '"), explode(',', $m[1])));
        $this->assertContains('.runner', array_map(fn ($d) => trim($d, " '"), explode(',', $m[1])));
    }

    public function test_the_vite_dev_server_does_not_watch_them(): void
    {
        $this->assertMatchesRegularExpression('/ignored:\s*\[[^\]]*\'\*\*\/\.claude\/worktrees\/\*\*\'[^\]]*\'\*\*\/\.runner\/\*\*\'/', $this->read('vite.config.js'));
    }
}
