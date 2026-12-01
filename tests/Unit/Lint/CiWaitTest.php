<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs wait_for_ci() of scripts/implement-stack.sh against a fake gh. The fake reports one CI
 * state per call, from a file of states, and keeps repeating the last one. Most cases move a
 * fake clock instead of sleeping; one uses the real clock.
 */
final class CiWaitTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/ci-wait-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir.'/pending-names', "Docs staleness\nTests\n");
        // --watch is the call that hung on 2026-12-01: a job GitHub kept reporting as in progress.
        file_put_contents($this->dir.'/gh', <<<'SH'
#!/bin/sh
echo "$*" >> "$FAKE_DIR/calls"
case "$*" in
  *--watch*) sleep 60 ;;
  *"--json name,bucket"*) cat "$FAKE_DIR/pending-names" ;;
  *"--json bucket"*)
    state=$(head -n 1 "$FAKE_DIR/states")
    if [ "$(wc -l < "$FAKE_DIR/states")" -gt 1 ]; then
      tail -n +2 "$FAKE_DIR/states" > "$FAKE_DIR/states.tmp" && mv "$FAKE_DIR/states.tmp" "$FAKE_DIR/states"
    fi
    echo "[{\"bucket\":\"$state\"}]" ;;
esac
exit 0
SH);
        chmod($this->dir.'/gh', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    /**
     * @param  list<string>  $states  the CI state of each poll, the last one repeating
     */
    private function states(array $states): void
    {
        file_put_contents($this->dir.'/states', implode("\n", $states)."\n");
    }

    /**
     * Runs a snippet with the runner sourced. $clock moves a fake clock by each sleep and
     * writes each sleep to $FAKE_DIR/sleeps.
     */
    private function snippet(string $code, bool $fakeClock = true, int $timeout = 30): Process
    {
        $script = realpath(__DIR__.'/../../../scripts/implement-stack.sh');
        $clock = $fakeClock
            ? 'FAKE_NOW=1000; clock_now() { echo "$FAKE_NOW"; }; '
                .'sleep() { echo "$1" >> "$FAKE_DIR/sleeps"; FAKE_NOW=$((FAKE_NOW + $1)); }; '
            : '';
        $p = new Process(['bash', '-c', "source $script; REPO=o/r; $clock$code"], $this->dir, [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
        ]);
        $p->setTimeout($timeout);
        $p->run();

        return $p;
    }

    /** @return list<string> */
    private function sleeps(): array
    {
        return is_file($this->dir.'/sleeps') ? file($this->dir.'/sleeps', FILE_IGNORE_NEW_LINES) : [];
    }

    private function calls(): string
    {
        return (string) @file_get_contents($this->dir.'/calls');
    }

    public function test_checks_that_stay_pending_end_the_wait_after_ten_minutes(): void
    {
        $this->states(['pending']);

        $p = $this->snippet('wait_for_ci 7 "$FAKE_DIR/pending.txt"');

        $this->assertSame("timeout\n", $p->getOutput(), $p->getErrorOutput());
        // 20 polls, 30 seconds apart, and the clock never passed the 600 seconds.
        $this->assertSame(array_fill(0, 20, '30'), $this->sleeps());
        $this->assertSame("Docs staleness\nTests\n", (string) file_get_contents($this->dir.'/pending.txt'));
    }

    public function test_the_wait_polls_instead_of_watching(): void
    {
        $this->states(['pending', 'pass']);

        $this->snippet('wait_for_ci 7');

        $this->assertStringNotContainsString('--watch', $this->calls());
    }

    public function test_a_shorter_deadline_ends_the_wait_with_one_last_poll_on_the_deadline(): void
    {
        $this->states(['pending']);

        $p = $this->snippet('CI_TIMEOUT=45; wait_for_ci 7');

        $this->assertSame("timeout\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertSame(['30', '15'], $this->sleeps());
    }

    public function test_checks_that_finish_on_the_last_poll_are_not_a_timeout(): void
    {
        $this->states(['pending', 'pending', 'pass']);

        $p = $this->snippet('CI_TIMEOUT=60; wait_for_ci 7');

        $this->assertSame("pass\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertSame(['30', '30'], $this->sleeps());
    }

    public function test_checks_that_go_pending_then_pass_still_pass(): void
    {
        $this->states(['pending', 'pending', 'pending', 'pass']);

        $p = $this->snippet('wait_for_ci 7 "$FAKE_DIR/pending.txt"');

        $this->assertSame("pass\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertSame(['30', '30', '30'], $this->sleeps());
        $this->assertFileDoesNotExist($this->dir.'/pending.txt');
    }

    public function test_checks_that_go_pending_then_fail_still_fail(): void
    {
        $this->states(['pending', 'fail']);

        $this->assertSame("fail\n", $this->snippet('wait_for_ci 7')->getOutput());
    }

    public function test_checks_that_are_already_done_need_no_wait(): void
    {
        $this->states(['pass']);

        $this->assertSame("pass\n", $this->snippet('wait_for_ci 7')->getOutput());
        $this->assertSame([], $this->sleeps());
    }

    public function test_the_real_clock_ends_the_wait_even_when_gh_watch_would_never_return(): void
    {
        $this->states(['pending']);
        $start = microtime(true);

        $p = $this->snippet('CI_TIMEOUT=2; CI_POLL_INTERVAL=1; wait_for_ci 7 "$FAKE_DIR/pending.txt"', false, 20);

        $this->assertSame("timeout\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertLessThan(10, microtime(true) - $start);
        $this->assertSame("Docs staleness\nTests\n", (string) file_get_contents($this->dir.'/pending.txt'));
    }

    public function test_the_deadline_defaults_to_ten_minutes_and_follows_the_option(): void
    {
        $this->assertSame("600\n", $this->snippet('echo $CI_TIMEOUT')->getOutput());
        $this->assertSame("90\n", $this->snippet('parse_args --ci-timeout 90; echo $CI_TIMEOUT')->getOutput());
    }

    public function test_the_option_takes_seconds_above_zero(): void
    {
        foreach (['0', '-5', 'ten', '1.5', ''] as $value) {
            $p = $this->snippet('parse_args --ci-timeout "'.$value.'"');

            $this->assertSame(1, $p->getExitCode(), "value '$value'");
            $this->assertStringContainsString('--ci-timeout takes a number of seconds above 0', $p->getErrorOutput());
        }
    }

    public function test_the_timeout_reason_names_the_pull_request_the_wait_and_the_pending_checks(): void
    {
        file_put_contents($this->dir.'/pending.txt', "Docs staleness\nTests\n");

        $p = $this->snippet('ci_timeout_reason https://github.com/o/r/pull/285 "$FAKE_DIR/pending.txt"');

        $reason = $p->getOutput();
        $this->assertStringContainsString('CI on https://github.com/o/r/pull/285 was still pending after 10 minutes', $reason);
        $this->assertStringContainsString("- Docs staleness\n- Tests\n", $reason);
        $this->assertStringContainsString('run the script again', $reason);
    }

    public function test_the_timeout_reason_says_so_when_the_pending_checks_could_not_be_read(): void
    {
        file_put_contents($this->dir.'/pending.txt', '');

        $p = $this->snippet('CI_TIMEOUT=90; ci_timeout_reason https://github.com/o/r/pull/7 "$FAKE_DIR/pending.txt"');

        $this->assertStringContainsString('still pending after 90 seconds', $p->getOutput());
        $this->assertStringContainsString('- (the list could not be read)', $p->getOutput());
    }

    public function test_a_wait_is_said_in_minutes_when_it_is_whole_minutes(): void
    {
        $this->assertSame('10 minutes', $this->snippet('wait_in_words 600')->getOutput());
        $this->assertSame('1 minute', $this->snippet('wait_in_words 60')->getOutput());
        $this->assertSame('90 seconds', $this->snippet('wait_in_words 90')->getOutput());
        $this->assertSame('1 second', $this->snippet('wait_in_words 1')->getOutput());
    }
}
