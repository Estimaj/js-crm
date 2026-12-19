<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * The run lock: a folder `<state>/run.lock` holding the holder's pid, its start time and its command, built whole and
 * renamed into place.
 * A real run and `--uiux-dry-run` take it, a plain `--dry-run` and `--help` do not, an EXIT trap releases it,
 * and a lock whose pid is gone, or whose pid now belongs to another process, is stale and can be taken over.
 */
final class RunnerLockTest extends TestCase
{
    use RunnerSandbox;

    private string $main;

    private string $state;

    /** @var list<Process> */
    private array $started = [];

    protected function setUp(): void
    {
        $this->sandboxUp('runner-lock');
        $this->main = $this->tmp.'/js-crm';
        $this->makeRepo($this->main);
        mkdir($this->main.'/scripts');
        copy($this->repoRoot.'/scripts/reviewers.json', $this->main.'/scripts/reviewers.json');
        $this->state = $this->main.'/.runner';
        $this->fakeBin('claude', "exit 0\n");
        $this->fakeBin('gh', <<<'SH'
case "$1 $2" in
  "auth status") exit 0 ;;
  "repo view") echo o/r ;;
  "issue list") ;;
  "issue view") echo "A ticket" ;;
  "pr list") ;;
esac
SH);
    }

    protected function tearDown(): void
    {
        foreach ($this->started as $p) {
            $p->stop(0);
        }
        $this->sandboxDown();
    }

    /**
     * Runs $code in bash with the runner's scripts sourced and STATE_DIR set.
     *
     * @param  array<string, string>  $env
     */
    private function lib(string $code, string $script = 'runner-paths.sh', array $env = []): Process
    {
        return $this->bash("source {$this->repoRoot}/scripts/$script; STATE_DIR={$this->state}; $code", $this->main, $env);
    }

    /**
     * Starts a process that takes the lock and keeps it until it is stopped. Returns its pid.
     *
     * @param  array<string, string>  $env
     */
    private function holder(array $env = []): int
    {
        $p = new Process(['bash', '-c', "source {$this->repoRoot}/scripts/runner-paths.sh; STATE_DIR={$this->state}; runner_lock_acquire holder || exit 3; echo ready; exec sleep 120"], $this->main, $env + $this->cleanEnv());
        $p->start();
        $this->started[] = $p;
        $this->waitUntil(fn () => str_contains($p->getOutput(), 'ready'));
        $this->assertStringContainsString('ready', $p->getOutput(), $p->getErrorOutput());

        return (int) $p->getPid();
    }

    /** Writes a lock folder by hand, the way a holder would have left it. */
    private function writeLock(string $pid, string $started, string $command = 'scripts/implement-stack.sh --issues 1'): void
    {
        mkdir($this->state.'/run.lock', 0777, true);
        file_put_contents($this->state.'/run.lock/started', $started."\n");
        file_put_contents($this->state.'/run.lock/command', $command."\n");
        file_put_contents($this->state.'/run.lock/pid', $pid."\n");
    }

    /** The start time of $pid the way the lock stores it: in the C locale and in UTC, whatever the environment says. */
    private function startTimeOf(int|string $pid, array $env = ['LC_ALL' => 'C', 'TZ' => 'UTC']): string
    {
        $p = new Process(['sh', '-c', "ps -o lstart= -p $pid | sed 's/^ *//; s/ *\$//; s/  */ /g'"], null, $env);
        $p->mustRun();

        return trim($p->getOutput());
    }

    /**
     * Environments that make `ps` print a process's start time differently from the C locale in UTC: another time
     * zone always, and another locale when one is installed. CI has no pt_PT, so the locale is looked up, not assumed.
     *
     * @return array<string, array<string, string>>
     */
    private function otherEnvironments(int $pid): array
    {
        $others = ['TZ=Asia/Tokyo' => ['TZ' => 'Asia/Tokyo'], 'TZ=America/Los_Angeles' => ['TZ' => 'America/Los_Angeles']];
        $installed = new Process(['locale', '-a']);
        $installed->run();
        $names = array_map('trim', explode("\n", $installed->getOutput()));
        foreach (['pt_PT.UTF-8', 'de_DE.UTF-8', 'fr_FR.UTF-8', 'ja_JP.UTF-8', 'pt_PT.utf8', 'de_DE.utf8', 'fr_FR.utf8', 'ja_JP.utf8'] as $locale) {
            if (in_array($locale, $names, true)) {
                $others['LC_ALL='.$locale] = ['LC_ALL' => $locale];
                break;
            }
        }
        // Keep the ones that change the text, so that a test using them can fail: without that it proves nothing.
        $reference = $this->startTimeOf($pid);
        foreach ($others as $name => $env) {
            if ($this->startTimeOf($pid, $env) === $reference) {
                unset($others[$name]);
            }
        }

        return $others;
    }

    /** The pid of a process that has already ended. */
    private function deadPid(): int
    {
        $p = new Process(['sh', '-c', 'echo $$']);
        $p->mustRun();

        return (int) trim($p->getOutput());
    }

    /** @param  array<string, string>  $env */
    private function lockState(array $env = []): string
    {
        $p = $this->lib('runner_lock_state', 'runner-paths.sh', $env);
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());

        return trim($p->getOutput());
    }

    public function test_without_a_lock_folder_the_state_is_free(): void
    {
        $this->assertSame('free', $this->lockState());
    }

    public function test_taking_the_lock_records_the_pid_the_start_time_and_the_command(): void
    {
        $p = $this->lib('runner_lock_acquire "scripts/implement-stack.sh --issues 7" && cat "$STATE_DIR/run.lock/pid"; echo "started=$(cat "$STATE_DIR/run.lock/started")"; echo "command=$(cat "$STATE_DIR/run.lock/command")"; echo "mine=$$"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $lines = explode("\n", trim($p->getOutput()));
        $this->assertSame($lines[3], 'mine='.$lines[0], 'the lock holds the pid of the process that took it');
        $this->assertStringStartsWith('started=', $lines[1]);
        $this->assertNotSame('started=', $lines[1]);
        $this->assertSame('command=scripts/implement-stack.sh --issues 7', $lines[2]);
    }

    public function test_a_lock_held_by_a_live_process_is_refused_and_left_alone(): void
    {
        $holder = $this->holder();

        $p = $this->lib('runner_lock_acquire second; echo "rc=$? holder=$LOCK_HOLDER"');

        $this->assertSame("rc=1 holder=$holder\n", $p->getOutput());
        $this->assertSame((string) $holder, trim((string) file_get_contents($this->state.'/run.lock/pid')));
        $this->assertSame("held $holder", $this->lockState());
    }

    public function test_a_lock_whose_process_is_gone_is_stale_and_is_taken_over(): void
    {
        $dead = $this->deadPid();
        $this->writeLock((string) $dead, 'Mon Jan  1 00:00:00 2001');

        $this->assertSame("stale $dead", $this->lockState());
        $p = $this->lib('runner_lock_acquire second; echo "rc=$?"; cat "$STATE_DIR/run.lock/pid"; echo "mine=$$"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        [$rc, $pid, $mine] = explode("\n", trim($p->getOutput()));
        $this->assertSame('rc=0', $rc);
        $this->assertSame('mine='.$pid, $mine);
        $this->assertSame([], glob($this->state.'/run.lock.stale.*') ?: [], 'the taken-over folder is cleaned up');
    }

    public function test_a_lock_whose_pid_now_belongs_to_another_process_is_stale(): void
    {
        $holder = $this->holder();
        // The same pid, but the lock remembers a different start time: the pid was reused.
        file_put_contents($this->state.'/run.lock/started', "Mon Jan  1 00:00:00 2001\n");

        $this->assertSame("stale $holder", $this->lockState());
        $p = $this->lib('runner_lock_acquire second; echo "rc=$?"');
        $this->assertSame("rc=0\n", $p->getOutput());
    }

    public function test_a_live_lock_stays_held_when_it_is_checked_from_another_time_zone_or_locale(): void
    {
        // The run may start from a Desktop task or cron and be checked from a shell, with another LC_ALL or TZ.
        $holder = $this->holder(['LC_ALL' => 'C', 'TZ' => 'UTC']);
        $others = $this->otherEnvironments($holder);
        $this->assertContains('TZ=Asia/Tokyo', array_keys($others), 'a time zone must change what ps prints, or this test cannot fail');

        foreach ($others as $name => $env) {
            $p = $this->lib('runner_lock_state', 'runner-paths.sh', $env);
            $this->assertSame("held $holder", trim($p->getOutput()), $name);
        }
        $p = $this->lib('runner_lock_acquire second; echo "rc=$? holder=$LOCK_HOLDER"', 'runner-paths.sh', ['TZ' => 'Asia/Tokyo']);
        $this->assertSame("rc=1 holder=$holder\n", $p->getOutput(), 'another run started from that time zone is still refused');
    }

    public function test_a_lock_taken_in_another_time_zone_or_locale_is_held_when_checked_in_the_default_one(): void
    {
        foreach ([['TZ' => 'Asia/Tokyo'], ['LC_ALL' => 'C', 'TZ' => 'America/Los_Angeles']] as $env) {
            foreach ($this->started as $earlier) {
                $earlier->stop(0);
            }
            $this->started = [];
            (new Process(['rm', '-rf', $this->state]))->run();
            $holder = $this->holder($env);

            $this->assertSame("held $holder", $this->lockState(), json_encode($env));
        }
    }

    public function test_the_start_time_in_the_lock_is_the_same_in_every_time_zone_and_locale(): void
    {
        $holder = $this->holder();
        $reference = $this->startTimeOf($holder);

        $this->assertSame($reference, trim((string) file_get_contents($this->state.'/run.lock/started')));
        foreach ([[], ['TZ' => 'Asia/Tokyo'], ['LC_ALL' => 'C', 'TZ' => 'America/Los_Angeles'], ...array_values($this->otherEnvironments($holder))] as $env) {
            $p = $this->lib('runner_proc_start '.$holder, 'runner-paths.sh', $env);
            $this->assertSame($reference, trim($p->getOutput()), json_encode($env));
        }
    }

    public function test_a_process_the_user_may_not_signal_still_counts_as_alive(): void
    {
        // Pid 1 belongs to root, so kill -0 fails with EPERM for anyone else.
        $this->writeLock('1', $this->startTimeOf(1));

        $this->assertSame('held 1', $this->lockState());
    }

    public function test_a_lock_folder_without_a_pid_is_stale_once_it_stays_that_way(): void
    {
        mkdir($this->state.'/run.lock', 0777, true);
        $settle = ['RUNNER_LOCK_SETTLE_SECONDS' => '0'];

        $this->assertSame('stale unknown', $this->lockState($settle));
        $p = $this->lib('runner_lock_acquire second; echo "rc=$?"', 'runner-paths.sh', $settle);
        $this->assertSame("rc=0\n", $p->getOutput());
    }

    public function test_outside_the_tests_the_settle_wait_is_at_least_one_second(): void
    {
        // The Lint sandbox sets RUNNER_TEST_SEAMS, and production never does, so this clears it first.
        $p = $this->lib(<<<'SH'
unset RUNNER_TEST_SEAMS
for v in 0 -1 soon 0.5 2 1.5; do echo "$v=$(RUNNER_LOCK_SETTLE_SECONDS=$v runner_settle_seconds)"; done
echo "unset=$(unset RUNNER_LOCK_SETTLE_SECONDS; runner_settle_seconds)"
SH);

        $this->assertSame("0=1\n-1=1\nsoon=1\n0.5=1\n2=2\n1.5=1.5\nunset=1\n", $p->getOutput(), $p->getErrorOutput());
    }

    public function test_in_the_tests_the_settle_wait_takes_the_zero_the_tests_set(): void
    {
        $p = $this->lib('for v in 0 0.5; do echo "$v=$(RUNNER_LOCK_SETTLE_SECONDS=$v runner_settle_seconds)"; done');

        $this->assertSame("0=0\n0.5=0.5\n", $p->getOutput(), $p->getErrorOutput());
    }

    public function test_outside_the_tests_a_folder_without_a_pid_still_waits_a_second_when_told_zero(): void
    {
        mkdir($this->state.'/run.lock', 0777, true);

        $started = microtime(true);
        $p = $this->lib('unset RUNNER_TEST_SEAMS; runner_lock_state', 'runner-paths.sh', ['RUNNER_LOCK_SETTLE_SECONDS' => '0']);
        $waited = microtime(true) - $started;

        $this->assertSame("stale unknown\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertGreaterThanOrEqual(1.0, $waited, 'the settle wait was skipped');
    }

    public function test_the_reap_pause_keeps_its_default_and_takes_only_a_positive_number(): void
    {
        // The reap pause has no floor and ignores the test switch, so these are the values production gets too.
        $p = $this->lib(<<<'SH'
for v in 0 -1 soon 0.01 0.5; do echo "$v=$(RUNNER_LOCK_REAP_PAUSE_SECONDS=$v runner_reap_pause_seconds)"; done
echo "unset=$(unset RUNNER_LOCK_REAP_PAUSE_SECONDS; runner_reap_pause_seconds)"
SH);

        $this->assertSame("0=0.1\n-1=0.1\nsoon=0.1\n0.01=0.01\n0.5=0.5\nunset=0.1\n", $p->getOutput(), $p->getErrorOutput());
    }

    public function test_the_lock_is_released_when_the_process_exits_after_die_and_after_a_clean_exit(): void
    {
        foreach (['exit 0', 'die "boom"'] as $ending) {
            $p = $this->lib("take_run_lock --issues 1; test -d \"\$STATE_DIR/run.lock\" && echo held; $ending", 'implement-stack.sh');

            $this->assertStringContainsString('held', $p->getOutput(), $ending);
            $this->assertDirectoryDoesNotExist($this->state.'/run.lock', "after: $ending");
        }
    }

    public function test_the_lock_is_released_when_the_process_is_stopped_by_a_signal(): void
    {
        // INT is left out: sent to the shell alone, a foreground child makes bash wait for it, and a terminal
        // sends INT to the whole process group. TERM and HUP reach the shell itself.
        foreach (['TERM' => SIGTERM, 'HUP' => SIGHUP] as $name => $signal) {
            $p = new Process(['bash', '-c', "source {$this->repoRoot}/scripts/implement-stack.sh; STATE_DIR={$this->state}; take_run_lock --issues 1; echo ready; while :; do sleep 0.1; done"], $this->main, $this->cleanEnv());
            $p->start();
            $this->started[] = $p;
            $this->waitUntil(fn () => str_contains($p->getOutput(), 'ready'));
            $this->assertDirectoryExists($this->state.'/run.lock');

            $p->signal($signal);
            $this->waitUntil(fn () => ! is_dir($this->state.'/run.lock'));

            $this->assertDirectoryDoesNotExist($this->state.'/run.lock', "after SIG$name");
            $p->stop(0);
        }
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

    public function test_a_process_killed_without_a_chance_to_clean_up_leaves_a_stale_lock_the_next_run_takes(): void
    {
        $holder = $this->holder();
        $this->started[0]->stop(0, SIGKILL);

        $this->assertSame("stale $holder", $this->lockState());
        $this->assertSame("rc=0\n", $this->lib('runner_lock_acquire next; echo "rc=$?"')->getOutput());
    }

    public function test_releasing_never_removes_a_lock_another_process_holds(): void
    {
        $holder = $this->holder();

        $this->lib('runner_lock_release');

        $this->assertSame("held $holder", $this->lockState());
    }

    public function test_two_runs_racing_for_a_stale_lock_never_both_get_it(): void
    {
        $dead = $this->deadPid();
        for ($round = 0; $round < 6; $round++) {
            (new Process(['rm', '-rf', $this->state]))->run();
            $signals = $this->tmp.'/race-'.$round;
            mkdir($signals);
            $this->writeLock((string) $dead, 'Mon Jan  1 00:00:00 2001');
            $racers = [];
            foreach ([1, 2] as $i) {
                $other = 3 - $i;
                // Each racer says it is ready, waits for the go, then tries the lock. The winner keeps the lock until
                // the other racer has tried too, so the loser always sees a live holder. The files are the signals.
                $r = new Process(['bash', '-c', "source {$this->repoRoot}/scripts/runner-paths.sh; STATE_DIR={$this->state}; touch $signals/ready.$i; while [ ! -e $signals/go ]; do :; done; if runner_lock_acquire racer; then echo won; touch $signals/tried.$i; while [ ! -e $signals/tried.$other ]; do sleep 0.01; done; else echo lost; touch $signals/tried.$i; fi"], $this->main, $this->cleanEnv());
                $r->setTimeout(10);
                $r->start();
                $racers[] = $r;
            }
            $this->waitUntil(fn () => is_file("$signals/ready.1") && is_file("$signals/ready.2"));
            touch("$signals/go");
            $results = [];
            foreach ($racers as $r) {
                $r->wait();
                $results[] = trim($r->getOutput());
            }

            sort($results);
            $this->assertSame(['lost', 'won'], $results, "round $round");
        }
    }

    public function test_the_lock_appears_with_all_three_files_in_it(): void
    {
        // mv is wrapped to look at the folder at the moment it is renamed into place. A lock made with mkdir and
        // filled afterwards would show a folder without a pid to a run that looks in between, and that run
        // would take the lock as stale.
        $log = $this->tmp.'/publish.log';
        $p = $this->lib('mv() { if [ "$2" = "$STATE_DIR/run.lock" ]; then for f in command started pid; do [ -s "$1/$f" ] || echo "missing $f" >>'.$log.'; done; echo published >>'.$log.'; fi; command mv "$@"; }; runner_lock_acquire first; echo "rc=$?"');

        $this->assertSame("rc=0\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertSame("published\n", file_get_contents($log));
        $this->assertSame([], glob($this->state.'/run.lock.new.*') ?: [], 'the folder it was built in is gone');
    }

    public function test_a_run_that_judged_the_lock_stale_looks_again_before_it_removes_anything(): void
    {
        // Another run took the lock after this one read it as stale. The first verdict is forged as "stale", the
        // way it read before the other run came; every later look is real. The holder's lock must stay as it is.
        $holder = $this->holder();
        $dead = $this->deadPid();
        $p = $this->lib(<<<SH
eval "\$(declare -f runner_lock_state | sed '1s/runner_lock_state/real_lock_state/')"
runner_lock_state() { if [ ! -e "\$STATE_DIR/looked" ]; then touch "\$STATE_DIR/looked"; echo "stale $dead"; else real_lock_state; fi; }
runner_lock_acquire second; echo "rc=\$? holder=\$LOCK_HOLDER"
SH);

        $this->assertSame("rc=1 holder=$holder\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertSame("held $holder", $this->lockState());
        $this->assertSame('holder', trim((string) file_get_contents($this->state.'/run.lock/command')));
        $inside = array_map('basename', glob($this->state.'/run.lock/*') ?: []);
        sort($inside);
        $this->assertSame(['command', 'pid', 'started'], $inside, 'nothing was put inside the live lock');
        $this->assertSame([], glob($this->state.'/run.lock.*') ?: [], 'no folder or guard was left behind');
    }

    public function test_a_reaping_guard_left_by_a_run_that_died_is_cleared_after_a_minute(): void
    {
        $dead = $this->deadPid();
        $this->writeLock((string) $dead, 'Mon Jan  1 00:00:00 2001');
        mkdir($this->state.'/run.lock.reaping');
        touch($this->state.'/run.lock.reaping', time() - 120);

        $p = $this->lib('runner_lock_acquire second; echo "rc=$?"');

        $this->assertSame("rc=0\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->state.'/run.lock.reaping');
    }

    public function test_a_run_gives_up_on_a_stale_lock_while_another_run_is_still_reaping_it(): void
    {
        $dead = $this->deadPid();
        $this->writeLock((string) $dead, 'Mon Jan  1 00:00:00 2001');
        mkdir($this->state.'/run.lock.reaping');

        $p = $this->lib('runner_lock_acquire second; echo "rc=$? holder=$LOCK_HOLDER"', 'runner-paths.sh', ['RUNNER_LOCK_REAP_PAUSE_SECONDS' => '0.01']);

        $this->assertSame("rc=1 holder=unknown\n", $p->getOutput(), $p->getErrorOutput());
        $this->assertSame("stale $dead", $this->lockState(), 'the stale lock is untouched');
        $this->assertSame([], glob($this->state.'/run.lock.new.*') ?: [], 'it cleaned up after itself');
    }

    public function test_a_real_run_refuses_to_start_while_another_run_holds_the_lock(): void
    {
        $holder = $this->holder();

        $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh --issues 5", $this->main);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString("pid $holder", $p->getErrorOutput());
        $this->assertSame("held $holder", $this->lockState());
    }

    public function test_a_uiux_dry_run_takes_the_lock_too_so_it_cannot_share_the_worktree_with_a_real_run(): void
    {
        $holder = $this->holder();

        $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh --uiux-dry-run 5", $this->main);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString("pid $holder", $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.claude/worktrees/runner', 'the refusal came before the worktree was made');
    }

    public function test_a_dry_run_together_with_uiux_dry_run_is_the_replay_and_takes_the_lock_too(): void
    {
        $holder = $this->holder();

        $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh --dry-run --uiux-dry-run 5", $this->main);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString("pid $holder", $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->main.'/.claude/worktrees/runner', 'the refusal came before the worktree was made');
        $this->assertSame("held $holder", $this->lockState());
    }

    public function test_the_two_dry_run_flags_in_either_order_hold_the_lock_while_the_replay_works(): void
    {
        // The branch of ticket 5 does not exist, so the replay dies after it took the lock and made the state folder.
        foreach (['--dry-run --uiux-dry-run 5', '--uiux-dry-run 5 --dry-run'] as $flags) {
            $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh $flags", $this->main);

            $this->assertSame(1, $p->getExitCode(), $flags);
            $this->assertStringContainsString('does not exist', $p->getErrorOutput(), $flags);
            $this->assertDirectoryExists($this->state, "$flags: the lock made the state folder, so the replay got past it");
            $this->assertDirectoryDoesNotExist($this->state.'/run.lock', "$flags: and the lock was released again");
        }
    }

    public function test_runner_start_refuses_while_the_lock_is_held_before_it_logs_anything(): void
    {
        $holder = $this->holder();

        $p = $this->bash("bash {$this->repoRoot}/scripts/runner-start.sh --issues 5", $this->main);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString("pid $holder", $p->getErrorOutput());
        $this->assertFileDoesNotExist($this->state.'/run.log');
        $this->assertSame("held $holder", $this->lockState());
    }

    public function test_a_plain_dry_run_and_help_take_no_lock_and_do_not_mind_one(): void
    {
        $holder = $this->holder();

        foreach (['--dry-run', '--help'] as $flag) {
            $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh $flag", $this->main);
            $this->assertSame(0, $p->getExitCode(), $flag.': '.$p->getErrorOutput());
        }
        $this->assertSame("held $holder", $this->lockState());
        $this->assertSame([], glob($this->state.'/run.lock.*') ?: []);
    }

    public function test_a_plain_dry_run_leaves_no_lock_behind_when_none_was_there(): void
    {
        $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh --dry-run", $this->main);

        $this->assertDirectoryDoesNotExist($this->state);
    }

    public function test_a_real_run_holds_the_lock_while_it_works_and_releases_it_when_it_ends(): void
    {
        // The queue is empty, so the run ends on its own: it must have made the state folder and gone again.
        $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh", $this->main);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('nothing to stack', $p->getOutput());
        $this->assertDirectoryExists($this->state);
        $this->assertDirectoryDoesNotExist($this->state.'/run.lock');
    }

    public function test_a_real_run_that_fails_releases_the_lock(): void
    {
        // The branch of ticket 5 does not exist, so the replay dies after it took the lock.
        $p = $this->bash("bash {$this->repoRoot}/scripts/implement-stack.sh --uiux-dry-run 5", $this->main);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('does not exist', $p->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->state.'/run.lock');
    }

    public function test_runner_status_only_reports_a_held_or_a_stale_lock_and_changes_nothing(): void
    {
        $holder = $this->holder();
        $before = $this->listing();

        $held = $this->bash("bash {$this->repoRoot}/scripts/runner-status.sh", $this->main);

        $this->assertStringContainsString("Run lock: held by pid $holder", $held->getOutput());
        $this->assertSame($before, $this->listing());

        (new Process(['rm', '-rf', $this->state.'/run.lock']))->run();
        $dead = $this->deadPid();
        $this->writeLock((string) $dead, 'Mon Jan  1 00:00:00 2001');
        $before = $this->listing();

        $stale = $this->bash("bash {$this->repoRoot}/scripts/runner-status.sh", $this->main);

        $this->assertStringContainsString("Run lock: stale, left by pid $dead", $stale->getOutput());
        $this->assertSame($before, $this->listing(), 'a stale lock is reported and not removed');
    }

    public function test_runner_status_says_nothing_about_the_lock_when_there_is_none(): void
    {
        $p = $this->bash("bash {$this->repoRoot}/scripts/runner-status.sh", $this->main);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('Run lock', $p->getOutput());
        $this->assertDirectoryDoesNotExist($this->state);
    }

    /** @return list<string> */
    private function listing(): array
    {
        $p = new Process(['find', $this->state, '-print'], null, null);
        $p->run();
        $lines = array_filter(explode("\n", $p->getOutput()));
        sort($lines);

        return array_values($lines);
    }
}
