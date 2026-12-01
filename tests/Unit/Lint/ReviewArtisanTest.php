<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/review-artisan.sh against a fake docker, the stand-in for the
 * ticket's stack container.
 */
final class ReviewArtisanTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/review-artisan-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/bin', 0777, true);
        mkdir($this->dir.'/My Tree');
        mkdir($this->dir.'/round');
        file_put_contents($this->dir.'/My Tree/.env', "APP_ENV=local\n");
        // The scripts sit in the fixture tree, so the wrapper finds its root from its own location.
        mkdir($this->dir.'/My Tree/scripts');
        foreach (['review-artisan.sh', 'stack-up.sh'] as $script) {
            copy(__DIR__.'/../../../scripts/'.$script, $this->dir.'/My Tree/scripts/'.$script);
        }
        mkdir($this->dir.'/Other');
        file_put_contents($this->dir.'/Other/.env', "APP_ENV=local\n");
        $this->fake('docker', 'echo "docker $*" >> "$FAKE_DIR/calls"; echo "Created Client #1"; exit ${FAKE_DOCKER_EXIT:-0}');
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
     * @param  array<string, string|false>  $extra
     */
    private function wrap(array $args, array $extra = []): Process
    {
        $p = new Process(['bash', $this->dir.'/My Tree/scripts/review-artisan.sh', ...$args], null, $extra + [
            'PATH' => $this->dir.'/bin:'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
            'REVIEW_STACK' => 'js-crm-my-tree',
            'REVIEW_LOG_DIR' => $this->dir.'/round',
        ]);
        $p->run();

        return $p;
    }

    private function calls(): string
    {
        return is_file($this->dir.'/calls') ? (string) file_get_contents($this->dir.'/calls') : '';
    }

    private function log(): string
    {
        $file = $this->dir.'/round/review-artisan.log';

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    public function test_it_runs_a_review_command_in_the_tickets_own_stack_and_logs_it(): void
    {
        $p = $this->wrap(['review:create', 'Client', 'name=Ana']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('Created Client #1', $p->getOutput());
        $this->assertStringContainsString('docker compose -p js-crm-my-tree', $this->calls());
        $this->assertStringContainsString('exec -T laravel.test php artisan review:create Client name=Ana', $this->calls());
        $this->assertMatchesRegularExpression('/^\S+\texit 0\treview:create Client name=Ana\tCreated Client #1$/m', $this->log());
    }

    public function test_it_returns_the_commands_failure_and_logs_it(): void
    {
        $p = $this->wrap(['review:find', 'Unicorn'], ['FAKE_DOCKER_EXIT' => '1']);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString("\texit 1\treview:find Unicorn\t", $this->log());
    }

    /** @return array<string, array{list<string>}> */
    public static function otherCommands(): array
    {
        return [
            'migrate' => [['migrate:fresh']],
            'tinker' => [['tinker']],
            'a lookalike' => [['reviewer:create']],
            'a path' => [['review:../x']],
            'no command' => [[]],
        ];
    }

    /** @param list<string> $args */
    #[DataProvider('otherCommands')]
    public function test_it_refuses_a_command_outside_the_review_family(array $args): void
    {
        $p = $this->wrap($args);

        $this->assertSame(2, $p->getExitCode());
        $this->assertSame('', $this->calls());
        $this->assertStringContainsString("\trefused\t", $this->log());
    }

    public function test_it_says_why_it_refuses_a_command(): void
    {
        $p = $this->wrap(['tinker']);

        $this->assertStringContainsString("only review: commands run here, and 'tinker' is not one", $p->getErrorOutput());
    }

    public function test_it_refuses_an_option_that_changes_the_environment_or_the_database(): void
    {
        foreach (['--env=production', '--env', '--envx=production', '--database=other', '--database'] as $option) {
            $p = $this->wrap(['review:reset', 'empty', $option]);

            $this->assertSame(2, $p->getExitCode(), $option);
            $this->assertStringContainsString('would change the target', $p->getErrorOutput());
        }
        $this->assertSame('', $this->calls());
    }

    public function test_it_refuses_a_target_that_is_not_the_tickets_own_stack(): void
    {
        $p = $this->wrap(['review:find', 'Client'], ['REVIEW_STACK' => 'js-crm-other']);

        $this->assertSame(2, $p->getExitCode());
        $this->assertStringContainsString("'js-crm-other' is not this ticket's own stack", $p->getErrorOutput());
        $this->assertSame('', $this->calls());
        $this->assertStringContainsString("\trefused\treview:find Client\t", $this->log());
    }

    public function test_it_ignores_a_root_from_the_caller(): void
    {
        // Neither STACK_ROOT nor the old test hook may move the target off this worktree.
        $p = $this->wrap(['review:find', 'Client'], [
            'STACK_ROOT' => $this->dir.'/Other',
            'REVIEW_TEST_STACK_ROOT' => $this->dir.'/Other',
            'REVIEW_STACK' => 'js-crm-other',
        ]);

        $this->assertSame(2, $p->getExitCode());
        $this->assertStringContainsString("'js-crm-other' is not this ticket's own stack", $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_it_does_not_pass_a_docker_target_from_the_caller_to_compose(): void
    {
        $this->fake('docker', 'echo "host=${DOCKER_HOST:-none} ctx=${DOCKER_CONTEXT:-none} file=${COMPOSE_FILE:-none}" >> "$FAKE_DIR/calls"');

        $p = $this->wrap(['review:find', 'Client'], [
            'DOCKER_HOST' => 'tcp://elsewhere:2375',
            'DOCKER_CONTEXT' => 'remote',
            'COMPOSE_FILE' => '/elsewhere/compose.yml',
        ]);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("host=none ctx=none file=none\n", $this->calls());
    }

    public function test_it_refuses_when_no_target_is_set(): void
    {
        $p = $this->wrap(['review:find', 'Client'], ['REVIEW_STACK' => '']);

        $this->assertSame(2, $p->getExitCode());
        $this->assertStringContainsString('no target', $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_it_refuses_an_app_environment_that_is_not_local_or_testing(): void
    {
        file_put_contents($this->dir.'/My Tree/.env', "APP_ENV=production\n");

        $p = $this->wrap(['review:reset', 'empty']);

        $this->assertSame(2, $p->getExitCode());
        $this->assertStringContainsString("APP_ENV is 'production'", $p->getErrorOutput());
        $this->assertSame('', $this->calls());
        $this->assertStringContainsString("\trefused\treview:reset empty\t", $this->log());
    }

    public function test_it_appends_every_call_to_the_log(): void
    {
        $this->wrap(['review:find', 'Client']);
        $this->wrap(['tinker']);
        $this->wrap(['review:create', 'Client']);

        $this->assertCount(3, array_filter(explode("\n", $this->log())));
    }

    public function test_it_will_not_run_without_a_folder_to_log_in(): void
    {
        $p = $this->wrap(['review:find', 'Client'], ['REVIEW_LOG_DIR' => '']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('REVIEW_LOG_DIR', $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }
}
