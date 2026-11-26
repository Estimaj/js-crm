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

    private const DUSK = 'Bash(php artisan dusk tests/Browser/ReviewScreenshotsTest.php)';

    private const SCRIPT = __DIR__.'/../../../scripts/post-review-comment.sh';

    /** @var array{models: array<string, string>, reviewers: array<string, array{model: string, allow: list<string>}>} */
    private array $config;

    protected function setUp(): void
    {
        $this->config = json_decode((string) file_get_contents(__DIR__.'/../../../scripts/reviewers.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_four_reviewers_are_configured_with_a_model_each(): void
    {
        $this->assertEqualsCanonicalizing(['standards', 'spec', 'security', 'uiux'], array_keys($this->config['reviewers']));
        foreach ($this->config['reviewers'] as $name => $reviewer) {
            $this->assertArrayHasKey($reviewer['model'], $this->config['models'], $name);
        }
    }

    public function test_security_uses_the_strongest_model_and_the_others_the_standard_one(): void
    {
        $this->assertSame('strongest', $this->config['reviewers']['security']['model']);
        foreach (['standards', 'spec', 'uiux'] as $name) {
            $this->assertSame('standard', $this->config['reviewers'][$name]['model'], $name);
        }
        $this->assertNotSame($this->config['models']['standard'], $this->config['models']['strongest']);
    }

    public function test_every_allow_list_has_the_post_call_and_nothing_that_edits_deletes_merges_closes_or_approves(): void
    {
        foreach ($this->config['reviewers'] as $name => $reviewer) {
            $this->assertContains(self::POST, $reviewer['allow'], $name);
            foreach ($reviewer['allow'] as $entry) {
                $this->assertDoesNotMatchRegularExpression('/edit|delete|merge|close|approve|gh |\bapi\b/i', $entry, "$name: $entry");
            }
        }
    }

    public function test_only_the_post_call_is_allowed_for_standards_spec_and_security(): void
    {
        foreach (['standards', 'spec', 'security'] as $name) {
            $this->assertSame([self::POST], $this->config['reviewers'][$name]['allow'], $name);
        }
    }

    public function test_uiux_adds_only_the_exact_dusk_run_with_no_wildcard_on_php_or_shell(): void
    {
        $this->assertEqualsCanonicalizing([self::POST, self::DUSK], $this->config['reviewers']['uiux']['allow']);
        $this->assertStringNotContainsString('*', self::DUSK);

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

    public function test_the_post_call_runs_gh_with_only_the_body_file_and_the_runners_target(): void
    {
        $dir = sys_get_temp_dir().'/post-review-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/gh', "#!/bin/sh\necho \"\$@\" > \"$dir/calls\"\n");
        chmod($dir.'/gh', 0755);
        file_put_contents($dir.'/body.md', 'hello');

        $process = new Process(['bash', self::SCRIPT, $dir.'/body.md'], null, [
            'PATH' => $dir.':'.getenv('PATH'),
            'REVIEW_REPO' => 'o/r',
            'REVIEW_PR' => '7',
        ]);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame("pr comment 7 --repo o/r --body-file $dir/body.md", trim((string) file_get_contents($dir.'/calls')));
        (new Process(['rm', '-rf', $dir]))->run();
    }
}
