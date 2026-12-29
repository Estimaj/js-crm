<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs the model and effort functions of scripts/implement-stack.sh: the reviewers.json checks, the
 * tier and reviewer lookups, the implement entry with its --model and --effort flags, and the
 * --effort flag on the claude call. A fake claude records the arguments it is started with.
 */
final class RunnerEffortTest extends TestCase
{
    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        $this->root = (string) realpath(__DIR__.'/../../..');
        $this->dir = sys_get_temp_dir().'/runner-effort-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir.'/claude', <<<'SH'
#!/bin/sh
printf '%s\n' "$@" > "$FAKE_DIR/claude-args"
SH);
        chmod($this->dir.'/claude', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    /** Sources the script in a shell with a worktree and state folder, then runs $code. */
    private function snippet(string $code): Process
    {
        $script = $this->root.'/scripts/implement-stack.sh';
        $p = new Process(['bash', '-c', "source $script; REPO=o/r; WORKTREE={$this->dir}; STATE_DIR={$this->dir}; $code"], null, [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
        ]);
        $p->run();

        return $p;
    }

    /** A folder whose scripts/reviewers.json is the real one after $edit has changed it. */
    private function configFolder(callable $edit): string
    {
        $config = json_decode((string) file_get_contents($this->root.'/scripts/reviewers.json'), true, flags: JSON_THROW_ON_ERROR);
        $edit($config);
        $folder = $this->dir.'/cfg-'.bin2hex(random_bytes(3));
        mkdir($folder.'/scripts', 0777, true);
        file_put_contents($folder.'/scripts/reviewers.json', json_encode($config, JSON_THROW_ON_ERROR));

        return $folder;
    }

    /** The value after a flag in the arguments the fake claude got, or null when the flag is absent. */
    private function valueOf(string $flag): ?string
    {
        $args = is_file($this->dir.'/claude-args') ? file($this->dir.'/claude-args', FILE_IGNORE_NEW_LINES) : [];
        $i = array_search($flag, $args ?: [], true);

        return $i === false ? null : ($args[$i + 1] ?? null);
    }

    public function test_the_implement_sessions_take_the_model_and_effort_of_the_implement_entry(): void
    {
        $p = $this->snippet("load_reviewers {$this->root}; load_implement; echo \"\$MODEL \$EFFORT\"");

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('claude-sonnet-5-6 medium', trim($p->getOutput()));
    }

    public function test_the_model_and_effort_flags_win_over_the_implement_entry(): void
    {
        $p = $this->snippet("parse_args --model claude-opus-5-5 --effort high; load_reviewers {$this->root}; load_implement; echo \"\$MODEL \$EFFORT\"");

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('claude-opus-5-5 high', trim($p->getOutput()));
    }

    public function test_an_effort_flag_outside_the_five_levels_is_refused(): void
    {
        $p = $this->snippet('parse_args --effort turbo');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString("--effort takes low, medium, high, xhigh or max, not 'turbo'", $p->getErrorOutput());
    }

    public function test_each_reviewer_runs_on_the_model_and_effort_of_its_tier(): void
    {
        $root = $this->configFolder(function (array &$config): void {
            $config['models']['strongest'] = ['model' => 'claude-fable-5-2', 'effort' => 'high'];
            $config['models']['planning'] = ['model' => 'claude-opus-5-5'];
        });

        $p = $this->snippet("load_reviewers $root; echo \"\$(reviewer_model security) \$(reviewer_effort security) \$(reviewer_model uiux-plan) [\$(reviewer_effort uiux-plan)] \$(tier_model standard) \$(tier_effort standard)\"");

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('claude-fable-5-2 high claude-opus-5-5 [] claude-haiku-5-5 xhigh', trim($p->getOutput()));
    }

    public function test_a_session_with_an_effort_starts_claude_with_it(): void
    {
        $p = $this->snippet('MODEL=claude-haiku-5-5; EFFORT=xhigh; printf prompt > "$STATE_DIR/prompt"; run_claude 00000000-0000-4000-8000-000000000001 name "$STATE_DIR/prompt" "$STATE_DIR/log"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('claude-haiku-5-5', $this->valueOf('--model'));
        $this->assertSame('xhigh', $this->valueOf('--effort'));
    }

    public function test_a_tier_without_an_effort_starts_claude_without_the_flag(): void
    {
        $root = $this->configFolder(function (array &$config): void {
            unset($config['models']['light']['effort']);
        });

        $p = $this->snippet("load_reviewers $root; MODEL=claude-haiku-5-5; EFFORT=\$(reviewer_effort uiux); printf prompt > \"\$STATE_DIR/prompt\"; run_claude 00000000-0000-4000-8000-000000000002 name \"\$STATE_DIR/prompt\" \"\$STATE_DIR/log\"");

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('claude-haiku-5-5', $this->valueOf('--model'));
        $this->assertNull($this->valueOf('--effort'));
    }

    public function test_reviewers_json_refuses_an_effort_level_that_does_not_exist(): void
    {
        $root = $this->configFolder(function (array &$config): void {
            $config['models']['standard']['effort'] = 'turbo';
        });

        $p = $this->snippet("load_reviewers $root; echo loaded");

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('reviewer configuration is missing or invalid', $p->getErrorOutput());
        $this->assertStringNotContainsString('loaded', $p->getOutput());
    }

    public function test_reviewers_json_refuses_a_config_without_an_implement_entry(): void
    {
        $root = $this->configFolder(function (array &$config): void {
            unset($config['implement']);
        });

        $p = $this->snippet("load_reviewers $root; echo loaded");

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('reviewer configuration is missing or invalid', $p->getErrorOutput());
        $this->assertStringNotContainsString('loaded', $p->getOutput());
    }
}
