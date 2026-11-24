<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/check-docs-index.php over the trees in tests/Fixtures/DocsIndex.
 */
final class DocsIndexCheckTest extends TestCase
{
    public function test_passing_tree_passes(): void
    {
        [$code, $output] = $this->check('passing');

        $this->assertSame(0, $code, $output);
    }

    public function test_unlinked_docs_file_fails_and_is_named(): void
    {
        [$code, $output] = $this->check('unlinked');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('docs/adr/0001-orphan.md', $output);
        $this->assertStringNotContainsString('docs/architecture.md', $output);
    }

    public function test_link_to_missing_file_fails_and_is_named(): void
    {
        [$code, $output] = $this->check('broken');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('docs/adr/0009-gone.md', $output);
    }

    public function test_current_repo_passes(): void
    {
        $process = new Process(['php', 'scripts/check-docs-index.php'], dirname(__DIR__, 3));
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    /** @return array{int, string} */
    private function check(string $fixture): array
    {
        $base = dirname(__DIR__, 3);
        $process = new Process(['php', 'scripts/check-docs-index.php', $base.'/tests/Fixtures/DocsIndex/'.$fixture], $base);
        $process->run();

        return [$process->getExitCode() ?? -1, $process->getErrorOutput().$process->getOutput()];
    }
}
