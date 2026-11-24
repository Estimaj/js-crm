<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/generate-quality.php against fixture results and reads the grades it writes.
 */
final class QualityGradesTest extends TestCase
{
    /** @return array<string, array{bool, bool, float, string}> */
    public static function backendCases(): array
    {
        return [
            'all pass, 100%' => [true, true, 100.0, 'A'],
            'all pass, 80% boundary' => [true, true, 80.0, 'A'],
            'all pass, 79.9%' => [true, true, 79.9, 'B'],
            'all pass, 50% boundary' => [true, true, 50.0, 'B'],
            'all pass, 49.9%' => [true, true, 49.9, 'C'],
            'static analysis fails' => [false, true, 95.0, 'C'],
            'code style fails' => [true, false, 95.0, 'C'],
        ];
    }

    #[DataProvider('backendCases')]
    public function test_backend_grade(bool $phpstan, bool $pint, float $coverage, string $expected): void
    {
        $doc = $this->generate(
            ['phpstan' => $phpstan, 'pint' => $pint, 'coverage' => $coverage],
            ['eslint' => true, 'tsc' => true],
        );

        $this->assertMatchesRegularExpression('/^\| Backend\s+\| '.$expected.'\s/m', $doc);
    }

    public function test_frontend_is_a_when_lint_and_types_pass_whatever_the_coverage(): void
    {
        $doc = $this->generate(
            ['phpstan' => true, 'pint' => true, 'coverage' => 10.0],
            ['eslint' => true, 'tsc' => true],
        );

        $this->assertMatchesRegularExpression('/^\| Frontend\s+\| A\s/m', $doc);
    }

    public function test_frontend_is_c_when_lint_or_types_fail(): void
    {
        $backend = ['phpstan' => true, 'pint' => true, 'coverage' => 90.0];

        $lint = $this->generate($backend, ['eslint' => false, 'tsc' => true]);
        $types = $this->generate($backend, ['eslint' => true, 'tsc' => false]);

        $this->assertMatchesRegularExpression('/^\| Frontend\s+\| C\s/m', $lint);
        $this->assertMatchesRegularExpression('/^\| Frontend\s+\| C\s/m', $types);
        $this->assertMatchesRegularExpression('/^\| Backend\s+\| A\s/m', $lint);
    }

    public function test_the_section_is_written_once_and_the_rest_of_the_doc_is_kept(): void
    {
        $doc = $this->generate(['phpstan' => true, 'pint' => true, 'coverage' => 85.0], ['eslint' => true, 'tsc' => true]);

        $this->assertStringContainsString('line coverage 85%', $doc);
        $this->assertStringContainsString("## Domains\n\nLater.", $doc);
        $this->assertSame(1, substr_count($doc, '| Backend'));
    }

    /**
     * @param  array<string, mixed>  $backend
     * @param  array<string, mixed>  $frontend
     */
    private function generate(array $backend, array $frontend): string
    {
        $dir = sys_get_temp_dir().'/quality-'.bin2hex(random_bytes(4));
        mkdir($dir.'/docs', 0777, true);
        copy(__DIR__.'/../../Fixtures/Quality/fresh/quality.md', $dir.'/docs/quality.md');
        file_put_contents($dir.'/results.json', json_encode(['backend' => $backend, 'frontend' => $frontend]));

        $process = new Process([PHP_BINARY, dirname(__DIR__, 3).'/scripts/generate-quality.php', $dir, '--results='.$dir.'/results.json']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $doc = (string) file_get_contents($dir.'/docs/quality.md');
        (new Process(['rm', '-rf', $dir]))->run();

        return $doc;
    }
}
