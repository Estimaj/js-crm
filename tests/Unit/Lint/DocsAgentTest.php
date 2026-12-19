<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/docs-agent.php in a throwaway git repo with a fake agent executable.
 */
final class DocsAgentTest extends TestCase
{
    private string $repo;

    private string $marker;

    protected function setUp(): void
    {
        $this->repo = sys_get_temp_dir().'/docs-agent-'.bin2hex(random_bytes(4));
        $this->marker = $this->repo.'.ran';
        mkdir($this->repo.'/docs', 0777, true);
        mkdir($this->repo.'/app', 0777, true);
        file_put_contents($this->repo.'/CLAUDE.md', "## Docs index\n\n- [`docs/arch.md`](docs/arch.md): layout.\n- [`GLOSSARY.md`](GLOSSARY.md): terms.\n");
        file_put_contents($this->repo.'/GLOSSARY.md', "# Glossary\n");
        file_put_contents($this->repo.'/docs/arch.md', "---\ncovers:\n  - app/**\n---\n# Arch\n");
        file_put_contents($this->repo.'/app/Foo.php', "<?php\n");
        $this->git(['init', '-q']);
        $this->git(['add', '.']);
        $this->git(['-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-qm', 'init']);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->repo, $this->marker]))->run();
    }

    public function test_covered_change_starts_the_agent_and_stages_its_doc_edit(): void
    {
        $this->stageCodeChange();

        $process = $this->runAgent('echo "agent was here" >> docs/arch.md');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertFileExists($this->marker);
        $this->assertContains('docs/arch.md', $this->stagedFiles());
        $this->assertContains('app/Foo.php', $this->stagedFiles());
    }

    public function test_agent_gets_a_fixed_read_and_docs_only_tool_list(): void
    {
        $this->stageCodeChange();

        $this->runAgent('echo "agent was here" >> docs/arch.md', args: 'printf "%s\n" "$@" > '.$this->marker.'.args');

        $args = (string) file_get_contents($this->marker.'.args');
        unlink($this->marker.'.args');
        $this->assertStringContainsString("Read,Glob,Grep,Edit,Write\n", $args);
        $this->assertStringContainsString('Edit(/docs/**)', $args);
        $this->assertStringNotContainsString('Bash', $args);
        $this->assertStringContainsString('dontAsk', $args);
    }

    public function test_no_covered_change_does_not_start_the_agent(): void
    {
        file_put_contents($this->repo.'/README.md', "hi\n");
        $this->git(['add', 'README.md']);

        $process = $this->runAgent('true');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertFileDoesNotExist($this->marker);
    }

    public function test_timeout_blocks_the_commit_with_a_message(): void
    {
        $this->stageCodeChange();

        $process = $this->runAgent('sleep 5', timeout: '1');

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('timed out after 1s', $process->getErrorOutput());
        $this->assertStringContainsString('docs/arch.md', $process->getErrorOutput());
    }

    public function test_fractional_timeout_blocks_the_commit_before_the_agent_finishes(): void
    {
        $this->stageCodeChange();

        $start = microtime(true);
        $process = $this->runAgent('sleep 5', timeout: '0.5');
        $elapsed = microtime(true) - $start;

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('timed out after 0.5s', $process->getErrorOutput());
        $this->assertLessThan(4.0, $elapsed, 'a 0.5 s timeout must not wait for the 5 s agent');
    }

    public function test_whole_second_timeout_is_honored(): void
    {
        $this->stageCodeChange();

        $start = microtime(true);
        $process = $this->runAgent('sleep 5', timeout: '2');
        $elapsed = microtime(true) - $start;

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('timed out after 2s', $process->getErrorOutput());
        $this->assertLessThan(4.0, $elapsed, 'a 2 s timeout must not wait for the 5 s agent');
    }

    public function test_zero_timeout_falls_back_to_300_seconds(): void
    {
        $this->assertFallsBackTo300Seconds('0');
    }

    public function test_zero_point_zero_timeout_falls_back_to_300_seconds(): void
    {
        $this->assertFallsBackTo300Seconds('0.0');
    }

    public function test_negative_timeout_falls_back_to_300_seconds(): void
    {
        $this->assertFallsBackTo300Seconds('-1');
    }

    public function test_non_numeric_timeout_falls_back_to_300_seconds(): void
    {
        $this->assertFallsBackTo300Seconds('abc');
    }

    public function test_infinite_timeout_falls_back_to_300_seconds(): void
    {
        $this->assertFallsBackTo300Seconds('1e999');
    }

    public function test_empty_timeout_is_treated_as_unset(): void
    {
        $process = $this->runCoveredChange('');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringNotContainsString('DOCS_AGENT_TIMEOUT', $process->getErrorOutput());
    }

    public function test_unset_timeout_runs_without_a_warning(): void
    {
        $process = $this->runCoveredChange(null);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringNotContainsString('DOCS_AGENT_TIMEOUT', $process->getErrorOutput());
    }

    public function test_failed_run_blocks_the_commit_with_a_message(): void
    {
        $this->stageCodeChange();

        $process = $this->runAgent('echo boom >&2; exit 3');

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('the agent failed (exit 3)', $process->getErrorOutput());
        $this->assertStringContainsString('by hand', $process->getErrorOutput());
    }

    public function test_agent_that_leaves_the_doc_stale_blocks_the_commit(): void
    {
        $this->stageCodeChange();

        $process = $this->runAgent('true');

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('left docs stale', $process->getErrorOutput());
    }

    public function test_edit_outside_the_docs_blocks_the_commit(): void
    {
        $this->stageCodeChange();

        $process = $this->runAgent('echo x >> app/Foo.php; echo y >> docs/arch.md');

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('app/Foo.php', $process->getErrorOutput());
    }

    /**
     * A setting that is not a number above 0 is ignored: the agent runs with the 300 s default,
     * and stderr says so, naming the value it used.
     */
    private function assertFallsBackTo300Seconds(string $timeout): void
    {
        $process = $this->runCoveredChange($timeout);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString("DOCS_AGENT_TIMEOUT=\"{$timeout}\" is not a number above 0, using 300 s", $process->getErrorOutput());
        $this->assertContains('docs/arch.md', $this->stagedFiles());
    }

    private function runCoveredChange(?string $timeout): Process
    {
        $this->stageCodeChange();

        return $this->runAgent('echo "agent was here" >> docs/arch.md', timeout: $timeout);
    }

    private function stageCodeChange(): void
    {
        file_put_contents($this->repo.'/app/Foo.php', "<?php\n// changed\n");
        $this->git(['add', 'app/Foo.php']);
    }

    private function runAgent(string $body, ?string $timeout = '30', string $args = 'true'): Process
    {
        $bin = $this->repo.'.agent.sh';
        file_put_contents($bin, "#!/bin/sh\ncat > /dev/null\ntouch {$this->marker}\n{$args}\n{$body}\n");
        chmod($bin, 0755);

        $process = new Process(
            ['php', 'scripts/docs-agent.php', '--root='.$this->repo],
            dirname(__DIR__, 3),
            ['DOCS_AGENT_BIN' => $bin, 'DOCS_AGENT_TIMEOUT' => $timeout ?? false] + $this->gitEnv(),
        );
        $process->run();
        unlink($bin);

        return $process;
    }

    /** @return list<string> */
    private function stagedFiles(): array
    {
        return array_values(array_filter(explode("\n", $this->git(['diff', '--cached', '--name-only']))));
    }

    /** @param list<string> $args */
    private function git(array $args): string
    {
        $process = new Process(['git', ...$args], $this->repo, $this->gitEnv());
        $process->mustRun();

        return $process->getOutput();
    }

    /**
     * Git hooks set GIT_INDEX_FILE and similar variables for the repository running the hook.
     * Point them at the throwaway repo, so the test never touches that repository's index.
     *
     * @return array<string, string>
     */
    private function gitEnv(): array
    {
        return [
            'GIT_DIR' => $this->repo.'/.git',
            'GIT_WORK_TREE' => $this->repo,
            'GIT_INDEX_FILE' => $this->repo.'/.git/index',
        ];
    }
}
