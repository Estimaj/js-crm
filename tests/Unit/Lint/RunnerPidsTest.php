<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * runner_pids (scripts/runner-lib.sh) counts the running scripts/implement-stack.sh processes, and runner-start refuses
 * while it counts one. The Lint suite narrows the count with RUNNER_PIDS_MARKER, so the runs other people have going on
 * this Mac are not counted: a run counts only when its command line also holds the marker word. These tests start a
 * stand-in run with a marker in its command line and check that it is counted, and that a run without the marker is not.
 */
final class RunnerPidsTest extends TestCase
{
    use RunnerSandbox;

    private string $main;

    /** @var list<Process> */
    private array $started = [];

    protected function setUp(): void
    {
        $this->sandboxUp('runner-pids');
        $this->main = $this->tmp.'/js-crm';
        $this->makeRepo($this->main);
        mkdir($this->main.'/scripts');
        // gh answers the one question runner_init asks, before runner-start refuses.
        $this->fakeBin('gh', "echo o/r\n");
    }

    protected function tearDown(): void
    {
        foreach ($this->started as $p) {
            $p->stop(0);
        }
        $this->sandboxDown();
    }

    /** A marker that no other test uses, so the runs it finds are this test's own. */
    private function marker(): string
    {
        return 'lint-run-'.bin2hex(random_bytes(6));
    }

    /**
     * Starts a stand-in for scripts/implement-stack.sh that sleeps until it is stopped, with $words on its command line,
     * as a real run's command line holds its arguments. It returns once the process is running.
     */
    private function fakeRun(string ...$words): Process
    {
        file_put_contents($this->main.'/scripts/implement-stack.sh', "echo ready\nwhile :; do sleep 0.1; done\n");
        $p = new Process(['bash', $this->main.'/scripts/implement-stack.sh', '--issues', '1', ...$words], $this->main, $this->cleanEnv());
        $p->start();
        $this->started[] = $p;
        $this->waitUntil(fn () => str_contains($p->getOutput(), 'ready'));
        $this->assertStringContainsString('ready', $p->getOutput(), $p->getErrorOutput());

        return $p;
    }

    /** Polls $condition for up to ten seconds. PHP caches a successful is_dir, so the cache is cleared each time. */
    private function waitUntil(callable $condition): void
    {
        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            clearstatcache();
            if ($condition()) {
                return;
            }
            usleep(20000);
        }
    }

    /** Runs runner_pids in bash with $marker as RUNNER_PIDS_MARKER. Null unsets the variable, as production has it. */
    private function runnerPids(?string $marker): Process
    {
        $unset = $marker === null ? 'unset RUNNER_PIDS_MARKER; ' : '';

        return $this->bash($unset."source {$this->repoRoot}/scripts/runner-lib.sh; runner_pids", $this->main, ['RUNNER_PIDS_MARKER' => $marker ?? '']);
    }

    public function test_a_live_run_whose_command_line_holds_the_marker_is_counted(): void
    {
        $marker = $this->marker();
        $run = $this->fakeRun($marker);

        $p = $this->runnerPids($marker);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame((string) $run->getPid(), trim($p->getOutput()));
    }

    public function test_a_live_run_without_the_marker_is_not_counted_while_the_marker_is_set(): void
    {
        $this->fakeRun('some-other-run');

        $p = $this->runnerPids($this->marker());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('', trim($p->getOutput()));
    }

    public function test_runner_start_refuses_while_a_run_carrying_the_marker_is_going(): void
    {
        $marker = $this->marker();
        $this->fakeRun($marker);

        $p = $this->bash("bash {$this->repoRoot}/scripts/runner-start.sh --issues 5", $this->main, ['RUNNER_PIDS_MARKER' => $marker]);

        $this->assertSame(1, $p->getExitCode(), $p->getOutput());
        $this->assertStringContainsString('a run is already going', $p->getErrorOutput());
        $this->assertFileDoesNotExist($this->main.'/.runner/run.log', 'it refused before it logged anything');
    }

    public function test_a_marker_of_letters_digits_dash_and_underscore_is_used(): void
    {
        $marker = 'Lint_run-'.bin2hex(random_bytes(4));
        $run = $this->fakeRun($marker);

        $p = $this->runnerPids($marker);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame((string) $run->getPid(), trim($p->getOutput()));
        $this->assertSame('', $p->getErrorOutput());
    }

    public function test_a_marker_with_any_other_character_is_ignored_and_every_run_counts(): void
    {
        $run = $this->fakeRun('plain-run');

        // "a)(b" would make pgrep fail, which hid every run before the check. The others are spliced into the
        // pattern as a regex and would match the wrong things.
        foreach (['a)(b', 'lint sandbox', 'lint.sandbox', "lint\n"] as $marker) {
            $p = $this->runnerPids($marker);

            $this->assertSame(0, $p->getExitCode(), json_encode($marker).': '.$p->getErrorOutput());
            // Other runs may be going on this Mac, so only this run's pid is looked for.
            $this->assertContains((string) $run->getPid(), explode("\n", trim($p->getOutput())), json_encode($marker));
            $this->assertStringContainsString('RUNNER_PIDS_MARKER', $p->getErrorOutput(), json_encode($marker));
        }
    }

    public function test_with_the_marker_unset_every_run_counts_and_nothing_is_said(): void
    {
        $run = $this->fakeRun('plain-run');

        $p = $this->runnerPids(null);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertContains((string) $run->getPid(), explode("\n", trim($p->getOutput())));
        $this->assertSame('', $p->getErrorOutput());
    }
}
