<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs stack_queue() of scripts/implement-stack.sh with a stub stack_issue() that reads its stdin,
 * as `claude -p` does when it is not a terminal. Every issue in the queue must still be stacked.
 */
final class StackQueueTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/stack-queue-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/bin', 0777, true);
        file_put_contents($this->dir.'/bin/gh', "#!/bin/sh\necho OPEN\n");
        chmod($this->dir.'/bin/gh', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    public function test_it_stacks_every_issue_even_when_a_step_reads_stdin(): void
    {
        $p = new Process(['bash', '-c', <<<'SH'
source "$SCRIPT"
REPO=o/r
stack_issue() { cat >/dev/null; printf '%s\n' "$1" >>"$FAKE_DIR/stacked"; }
stack_queue "$QUEUE" main
SH], null, [
            'PATH' => $this->dir.'/bin:'.getenv('PATH'),
            'SCRIPT' => realpath(__DIR__.'/../../../scripts/implement-stack.sh'),
            'QUEUE' => "190\tFirst\n191\tSecond\n192\tThird\n",
            'FAKE_DIR' => $this->dir,
        ]);
        $p->run();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("190\n191\n192\n", file_get_contents($this->dir.'/stacked'));
    }
}
