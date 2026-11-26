<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/stack-down.sh against a fake docker.
 */
final class StackDownTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/stack-down-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/bin', 0777, true);
        mkdir($this->dir.'/My Tree');
        mkdir($this->dir.'/alive');
        file_put_contents($this->dir.'/My Tree/.env', "APP_ENV=local\n");
        $this->fake('docker', 'echo "docker $*" >> "$FAKE_DIR/calls"; '
            .'[ "$1" = info ] && exit ${FAKE_DOCKER_INFO_EXIT:-0}; '
            .'[ "$1" = ps ] && { printf "%b" "${FAKE_PS:-}"; exit 0; }; '
            .'[ "$1" = compose ] && [ -n "${FAKE_DOWN_EXIT:-}" ] && exit $FAKE_DOWN_EXIT; exit 0');
        $this->fake('gh', 'echo "gh version 2.60.1 (2025-01-01)"');
        $this->fake('lsof', 'exit 1');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    private function fake(string $name, string $body): void
    {
        file_put_contents($this->dir.'/bin/'.$name, "#!/bin/sh\n$body\n");
        chmod($this->dir.'/bin/'.$name, 0755);
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $extra
     */
    private function down(array $args, array $extra = []): Process
    {
        $p = new Process(['bash', realpath(__DIR__.'/../../../scripts/stack-down.sh'), ...$args], null, $extra + [
            'PATH' => $this->dir.'/bin:'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
            'STACK_ROOT' => $this->dir.'/My Tree',
        ]);
        $p->run();

        return $p;
    }

    private function calls(): string
    {
        return is_file($this->dir.'/calls') ? (string) file_get_contents($this->dir.'/calls') : '';
    }

    public function test_stop_removes_only_this_worktrees_stack(): void
    {
        $p = $this->down(['stop']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('docker compose -p js-crm-my-tree down -v --remove-orphans', $this->calls());
        $this->assertSame(1, substr_count($this->calls(), ' down '));
    }

    public function test_stop_refuses_the_primary_checkout(): void
    {
        mkdir($this->dir.'/My Tree/.git');

        $p = $this->down(['stop']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('primary checkout', $p->getErrorOutput());
        $this->assertStringNotContainsString(' down ', $this->calls());
    }

    public function test_run_stops_the_stack_after_a_passing_check(): void
    {
        $p = $this->down(['run', '--', 'true']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('compose -p js-crm-my-tree down', $this->calls());
    }

    public function test_run_stops_the_stack_and_exits_non_zero_when_the_check_fails(): void
    {
        $p = $this->down(['run', '--', 'sh', '-c', 'exit 3']);

        $this->assertSame(3, $p->getExitCode());
        $this->assertStringContainsString('compose -p js-crm-my-tree down', $this->calls());
    }

    public function test_run_fails_when_the_check_passes_but_the_stop_fails(): void
    {
        $p = $this->down(['run', '--', 'true'], ['FAKE_DOWN_EXIT' => '1']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('could not stop the stack', $p->getErrorOutput());
    }

    public function test_run_keeps_the_checks_status_when_docker_is_not_running(): void
    {
        $p = $this->down(['run', '--', 'sh', '-c', 'exit 3'], ['FAKE_DOCKER_INFO_EXIT' => '1']);

        $this->assertSame(3, $p->getExitCode());
        $this->assertStringContainsString('could not stop the stack', $p->getErrorOutput());
    }

    public function test_run_keeps_the_checks_status_when_the_checkout_is_primary(): void
    {
        mkdir($this->dir.'/My Tree/.git');

        $p = $this->down(['run', '--', 'sh', '-c', 'exit 3']);

        $this->assertSame(3, $p->getExitCode());
        $this->assertStringContainsString('could not stop the stack', $p->getErrorOutput());
    }

    public function test_sweep_continues_past_a_failed_removal_and_exits_non_zero(): void
    {
        $gone = $this->dir.'/gone';
        $ps = "js-crm-a\\t$gone\\njs-crm-b\\t$gone\\n";

        $p = $this->down(['sweep'], ['FAKE_PS' => $ps, 'FAKE_DOWN_EXIT' => '1']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('compose -p js-crm-b down', $this->calls());
        $this->assertStringContainsString('Swept 0 stack(s).', $p->getOutput());
    }

    public function test_sweep_removes_stacks_whose_worktree_is_gone_and_keeps_the_rest(): void
    {
        $gone = $this->dir.'/gone';
        $alive = $this->dir.'/alive';
        $ps = "js-crm-gone\\t$gone\\n"
            ."js-crm-alive\\t$alive\\n"
            ."other-app\\t$gone\\n"
            ."js-crm-gone\\t$gone\\n";

        $p = $this->down(['sweep'], ['FAKE_PS' => $ps]);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $calls = $this->calls();
        $this->assertSame(1, substr_count($calls, 'compose -p js-crm-gone down -v --remove-orphans'));
        $this->assertStringNotContainsString('js-crm-alive down', $calls);
        $this->assertStringNotContainsString('-p other-app', $calls);
        $this->assertStringContainsString('keeping js-crm-alive', $p->getOutput());
    }
}
