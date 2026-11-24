<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/check-docs-stale.php over the trees in tests/Fixtures/DocsStale.
 */
final class DocsStaleCheckTest extends TestCase
{
    public function test_covered_code_without_its_doc_fails_and_names_the_doc(): void
    {
        [$code, $output] = $this->check('covered', ['app/Providers/AppServiceProvider.php']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('docs/architecture.md', $output);
        $this->assertStringContainsString('app/Providers/AppServiceProvider.php', $output);
        $this->assertStringNotContainsString('docs/notes.md', $output);
    }

    public function test_single_star_does_not_cross_folders(): void
    {
        [$code] = $this->check('covered', ['config/nested/deep.php']);
        $this->assertSame(0, $code);

        [$code] = $this->check('covered', ['config/app.php']);
        $this->assertSame(1, $code);
    }

    public function test_double_star_matches_zero_or_more_folders(): void
    {
        [$code] = $this->check('covered', ['lib/Foo.php']);
        $this->assertSame(1, $code);

        [$code] = $this->check('covered', ['lib/a/b/Foo.php']);
        $this->assertSame(1, $code);
    }

    public function test_covered_code_with_its_doc_passes(): void
    {
        [$code, $output] = $this->check('covered', ['app/Providers/AppServiceProvider.php', 'docs/architecture.md']);

        $this->assertSame(0, $code, $output);
    }

    public function test_no_covered_code_passes(): void
    {
        [$code, $output] = $this->check('covered', ['app/Models/Client.php', 'README.md']);

        $this->assertSame(0, $code, $output);
    }

    public function test_docs_without_a_declaration_are_never_checked(): void
    {
        [$code, $output] = $this->check('optout', ['app/Providers/AppServiceProvider.php', 'app/Models/Client.php']);

        $this->assertSame(0, $code, $output);
    }

    public function test_architecture_notes_declare_what_they_cover(): void
    {
        $base = dirname(__DIR__, 3);
        $process = new Process(['php', 'scripts/check-docs-stale.php', '--files=phpstan.neon'], $base);
        $process->run();

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('docs/architecture.md', $process->getErrorOutput());
    }

    /**
     * @param  list<string>  $changed
     * @return array{int, string}
     */
    private function check(string $fixture, array $changed): array
    {
        $base = dirname(__DIR__, 3);
        $process = new Process([
            'php', 'scripts/check-docs-stale.php',
            $base.'/tests/Fixtures/DocsStale/'.$fixture,
            '--files='.implode(',', $changed),
        ], $base);
        $process->run();

        return [$process->getExitCode() ?? -1, $process->getErrorOutput().$process->getOutput()];
    }
}
