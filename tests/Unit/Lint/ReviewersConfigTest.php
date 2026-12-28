<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Checks scripts/reviewers.json, the one file that names each reviewer's model and allow-list.
 */
final class ReviewersConfigTest extends TestCase
{
    private const POST = 'Bash(scripts/post-review-comment.sh:*)';

    /** The browser test the runner runs, in each database state. Reviewers never run it. */
    private const DUSK_COMMAND = 'php artisan dusk tests/Browser/PageScreenshotsTest.php';

    private const SCRIPT = __DIR__.'/../../../scripts/post-review-comment.sh';

    /** @var array{implement: array{model: string, effort?: string, timeLimitMinutes?: int}, models: array<string, array{model: string, effort?: string}>, reviewers: array<string, array{model: string, allow: list<string>}>} */
    private array $config;

    /** A throwaway folder per test, holding a fake gh and the runner's round folder. */
    private string $dir = '';

    protected function setUp(): void
    {
        $this->config = json_decode((string) file_get_contents(__DIR__.'/../../../scripts/reviewers.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->dir = sys_get_temp_dir().'/post-review-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/round', 0777, true);
        file_put_contents($this->dir.'/gh', "#!/bin/sh\necho \"\$@\" > \"{$this->dir}/calls\"\n");
        chmod($this->dir.'/gh', 0755);
    }

    /** Removes the folder even when an assertion fails. */
    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();

        parent::tearDown();
    }

    public function test_the_planning_session_has_its_own_tier_on_haiku_apart_from_the_reviewer(): void
    {
        $this->assertSame('planning', $this->config['reviewers']['uiux-plan']['model']);
        $this->assertSame('claude-haiku-5-5', $this->config['models']['planning']['model']);
        $this->assertNotSame($this->config['reviewers']['uiux']['model'], $this->config['reviewers']['uiux-plan']['model']);
        $this->assertSame('claude-haiku-5-5', $this->config['models'][$this->config['reviewers']['uiux']['model']]['model']);
    }

    public function test_the_implement_sessions_run_on_sonnet_at_medium_from_their_own_entry(): void
    {
        $this->assertSame('claude-sonnet-5-6', $this->config['implement']['model']);
        $this->assertSame('medium', $this->config['implement']['effort']);
    }

    public function test_the_implement_sessions_have_a_wall_clock_limit_in_the_configuration(): void
    {
        $this->assertSame(45, $this->config['implement']['timeLimitMinutes']);
    }

    public function test_every_tier_and_the_implement_entry_name_a_model_and_an_effort_level_when_they_set_one(): void
    {
        $levels = ['low', 'medium', 'high', 'xhigh', 'max'];
        $tiers = $this->config['models'] + ['implement' => $this->config['implement']];
        foreach ($tiers as $name => $tier) {
            $this->assertNotSame('', $tier['model'], $name);
            if (array_key_exists('effort', $tier)) {
                $this->assertContains($tier['effort'], $levels, $name);
            }
        }
    }

    public function test_the_uiux_session_has_a_spend_cap_and_a_time_limit_in_the_configuration(): void
    {
        $this->assertSame(3, $this->config['reviewers']['uiux']['maxBudgetUsd']);
        $this->assertSame(20, $this->config['reviewers']['uiux']['timeLimitMinutes']);
    }

    public function test_the_reviewers_and_the_planning_session_are_configured_with_a_model_each(): void
    {
        $this->assertEqualsCanonicalizing(['standards', 'spec', 'security', 'uiux', 'uiux-plan'], array_keys($this->config['reviewers']));
        foreach ($this->config['reviewers'] as $name => $reviewer) {
            $this->assertArrayHasKey($reviewer['model'], $this->config['models'], $name);
        }
    }

    /**
     * Security keeps a tier of its own, so it can be raised without the others. Today that tier is
     * Haiku too: on planted security bugs it caught as many as Opus did, for far less.
     */
    public function test_security_uses_its_own_tier_and_the_others_the_standard_one(): void
    {
        $this->assertSame('strongest', $this->config['reviewers']['security']['model']);
        foreach (['standards', 'spec'] as $name) {
            $this->assertSame('standard', $this->config['reviewers'][$name]['model'], $name);
        }
        $this->assertSame('light', $this->config['reviewers']['uiux']['model']);
        $this->assertSame(['model' => 'claude-haiku-5-5', 'effort' => 'medium'], $this->config['models']['strongest']);
    }

    public function test_every_allow_list_has_the_post_call_and_nothing_that_edits_deletes_merges_closes_or_approves(): void
    {
        foreach ($this->config['reviewers'] as $name => $reviewer) {
            $this->assertContains(self::POST, $reviewer['allow'], $name);
            foreach ($reviewer['allow'] as $entry) {
                if (str_starts_with($entry, 'Bash(')) {
                    $this->assertDoesNotMatchRegularExpression('/edit|delete|merge|close|approve|gh |\bapi\b/i', $entry, "$name: $entry");
                }
            }
        }
    }

    public function test_every_reviewer_but_the_uiux_one_is_allowed_only_the_post_call(): void
    {
        foreach ($this->config['reviewers'] as $name => $reviewer) {
            if ($name !== 'uiux') {
                $this->assertSame([self::POST], $reviewer['allow'], $name);
            }
        }
    }

    public function test_the_uiux_reviewer_is_allowed_the_post_call_the_wrapper_and_the_listed_browser_tools_only(): void
    {
        $tools = ['navigate', 'navigate_back', 'snapshot', 'click', 'type', 'fill_form', 'select_option', 'press_key', 'hover', 'resize',
            'take_screenshot', 'wait_for', 'console_messages', 'network_requests', 'tabs', 'handle_dialog', 'find', 'close'];
        $expected = [self::POST, 'Bash(scripts/review-artisan.sh:*)', ...array_map(fn (string $t) => 'mcp__playwright__browser_'.$t, $tools)];

        $this->assertEqualsCanonicalizing($expected, $this->config['reviewers']['uiux']['allow']);
        $this->assertCount(18, $tools);
    }

    public function test_the_runner_runs_the_browser_test_with_the_exact_command_and_no_wildcard(): void
    {
        $runner = (string) file_get_contents(__DIR__.'/../../../scripts/implement-stack.sh');

        $this->assertStringContainsString(self::DUSK_COMMAND, $runner);
        $this->assertStringNotContainsString('dusk tests/Browser/*', $runner);
    }

    public function test_no_allow_list_has_a_wildcard_on_php_or_shell(): void
    {
        foreach ($this->config['reviewers'] as $name => $reviewer) {
            foreach ($reviewer['allow'] as $entry) {
                $this->assertDoesNotMatchRegularExpression('/^Bash\((php|sh|bash|zsh|env|npx?|composer)\b.*\*/', $entry, $name);
                $this->assertNotSame('Bash(*)', $entry, $name);
            }
        }
    }

    public function test_the_post_call_has_no_edit_flags(): void
    {
        $lines = explode("\n", (string) file_get_contents(self::SCRIPT));
        $code = implode("\n", array_filter($lines, fn (string $l) => ! str_starts_with(ltrim($l), '#')));

        $this->assertStringContainsString('gh pr comment', $code);
        $this->assertStringNotContainsString('--edit', $code);
        $this->assertStringNotContainsString('--delete', $code);
    }

    /**
     * Runs the post call with the runner's settings. A null $bodyDir leaves REVIEW_BODY_DIR unset.
     *
     * @param  list<string>  $args
     */
    private function post(array $args, ?string $bodyDir = null): Process
    {
        $env = [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'REVIEW_REPO' => 'o/r',
            'REVIEW_PR' => '7',
            'REVIEW_HEADING' => '## Round 1: Spec',
            'REVIEW_URL_FILE' => $this->dir.'/url',
        ];
        if ($bodyDir !== null) {
            $env['REVIEW_BODY_DIR'] = $bodyDir;
        }

        $process = new Process(['bash', self::SCRIPT, ...$args], null, $env);
        $process->run();

        return $process;
    }

    private function assertNothingWasPosted(): void
    {
        $this->assertFileDoesNotExist($this->dir.'/calls', 'gh must not be called for a refused body');
    }

    public function test_the_post_call_runs_gh_with_only_the_body_file_and_the_runners_target(): void
    {
        file_put_contents($this->dir.'/round/body.md', "## Round 1: Spec\n\n### Passed\nx\n\n### Failed\nx\n\n### Wrong\nx\n\n### Right\nx\n\nVerdict: pass\n");

        $process = $this->post([$this->dir.'/round/body.md'], $this->dir.'/round');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame("pr comment 7 --repo o/r --body-file {$this->dir}/round/body.md", trim((string) file_get_contents($this->dir.'/calls')));
    }

    public function test_the_post_call_refuses_a_body_outside_the_runners_folder(): void
    {
        file_put_contents($this->dir.'/elsewhere.md', 'hello');

        $process = $this->post([$this->dir.'/elsewhere.md'], $this->dir.'/round');

        $this->assertSame(2, $process->getExitCode());
        $this->assertStringContainsString('must sit directly in', $process->getErrorOutput());
        $this->assertNothingWasPosted();
    }

    public function test_the_post_call_refuses_a_body_in_a_subfolder_of_the_runners_folder(): void
    {
        mkdir($this->dir.'/round/sub');
        file_put_contents($this->dir.'/round/sub/body.md', 'hello');

        $process = $this->post([$this->dir.'/round/sub/body.md'], $this->dir.'/round');

        $this->assertSame(2, $process->getExitCode());
        $this->assertNothingWasPosted();
    }

    public function test_the_post_call_refuses_a_path_that_climbs_out_of_the_runners_folder(): void
    {
        file_put_contents($this->dir.'/elsewhere.md', 'hello');

        $process = $this->post([$this->dir.'/round/../elsewhere.md'], $this->dir.'/round');

        $this->assertSame(2, $process->getExitCode());
        $this->assertNothingWasPosted();
    }

    public function test_the_post_call_refuses_a_symbolic_link_to_a_file_elsewhere(): void
    {
        file_put_contents($this->dir.'/elsewhere.md', 'hello');
        symlink($this->dir.'/elsewhere.md', $this->dir.'/round/body.md');

        $process = $this->post([$this->dir.'/round/body.md'], $this->dir.'/round');

        $this->assertSame(2, $process->getExitCode());
        $this->assertStringContainsString('symbolic link', $process->getErrorOutput());
        $this->assertNothingWasPosted();
    }

    public function test_the_post_call_refuses_to_run_when_the_runner_has_not_set_its_folder(): void
    {
        file_put_contents($this->dir.'/round/body.md', 'hello');

        $process = $this->post([$this->dir.'/round/body.md']);

        $this->assertNotSame(0, $process->getExitCode());
        $this->assertStringContainsString('REVIEW_BODY_DIR is not set', $process->getErrorOutput());
        $this->assertNothingWasPosted();
    }

    public function test_the_post_call_takes_exactly_one_argument(): void
    {
        file_put_contents($this->dir.'/round/body.md', 'hello');

        $process = $this->post([$this->dir.'/round/body.md', '--edit-last'], $this->dir.'/round');

        $this->assertSame(2, $process->getExitCode());
        $this->assertNothingWasPosted();
    }
}
