<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs run_reviewer() of scripts/implement-stack.sh against a fake GitHub CLI and a fake claude, and checks
 * what a run produces: the prompt files, the parent file and the arguments the session was started with.
 */
final class ReviewerParentSpecTest extends TestCase
{
    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        $this->root = (string) realpath(__DIR__.'/../../..');
        $this->dir = sys_get_temp_dir().'/reviewer-parent-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state', 0777, true);
        mkdir($this->dir.'/bin');
        file_put_contents($this->dir.'/bin/claude', <<<'SH'
#!/bin/sh
printf '%s\n' "$@" > "$FAKE_DIR/args-$REVIEW_HEADING"
SH);
        chmod($this->dir.'/bin/claude', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    private function runReviewer(string $name): Process
    {
        $script = $this->root.'/scripts/implement-stack.sh';
        $p = new Process(['bash', '-c', "source $script; STATE_DIR={$this->dir}/state; WORKTREE={$this->dir}; REPO=o/r; "
            .'load_reviewers '.$this->root.'; run_reviewer 5 7 1 main '.$name], null, [
                'PATH' => $this->dir.'/bin:'.getenv('PATH'),
                'FAKE_DIR' => $this->dir,
            ]);
        $p->run();
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());

        return $p;
    }

    private function round(): string
    {
        return $this->dir.'/state/issue-5/round-1';
    }

    /** Makes a run's output comparable: the temporary folder and the random session id are replaced. */
    private function normalised(string $text): string
    {
        return (string) preg_replace('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/m', '<session-id>', str_replace($this->dir, '<tmp>', $text));
    }

    /** The arguments the session was started with, minus the prompt (which is compared as a file). */
    private function startedWith(string $name): string
    {
        $key = strtolower($name);
        $prompt = rtrim((string) file_get_contents($this->round()."/$key.prompt.md"), "\n");
        $text = (string) file_get_contents($this->dir."/args-## Round 1: $name");
        $this->assertStringContainsString($prompt, $text);

        return $this->normalised(str_replace($prompt, '<prompt>', $text));
    }

    /** @return array<string, array{string}> */
    public static function unchangedReviewers(): array
    {
        return ['Standards' => ['Standards'], 'Security' => ['Security']];
    }

    /**
     * The baseline in tests/Fixtures/Runner/baseline was captured before the parent file existed. The Standards and
     * Security reviewers must keep that prompt and those permissions, so a change that touches them shows here.
     */
    #[DataProvider('unchangedReviewers')]
    public function test_the_standards_and_security_reviewers_match_the_baseline(string $name): void
    {
        $key = strtolower($name);
        $this->runReviewer($name);

        $this->assertSame(
            (string) file_get_contents("{$this->root}/tests/Fixtures/Runner/baseline/$key.prompt.md"),
            $this->normalised((string) file_get_contents($this->round()."/$key.prompt.md")),
        );
        $this->assertSame(
            (string) file_get_contents("{$this->root}/tests/Fixtures/Runner/baseline/$key.args"),
            $this->startedWith($name),
        );
    }
}
