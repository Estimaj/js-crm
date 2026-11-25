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
        $this->assertStringContainsString("## Domains\n\n", $doc);
        $this->assertStringContainsString("\n\nAfter.", $doc);
        $this->assertSame(1, substr_count($doc, '| Backend'));
    }

    public function test_a_domain_with_no_matching_files_is_not_started(): void
    {
        $doc = $this->generateDomains(['People' => ['files' => ['app/Models/Client.php'], 'tests' => []]], []);

        $this->assertMatchesRegularExpression('/^\| People\s+\| not started\s/m', $doc);
        $this->assertStringContainsString('0 files, 0 tests', $doc);
    }

    public function test_a_domain_with_files_and_no_tests_is_c(): void
    {
        $doc = $this->generateDomains(
            ['People' => ['files' => ['app/Models/Client.php'], 'tests' => ['tests/Feature/Clientes/**']]],
            ['app/Models/Client.php'],
        );

        $this->assertMatchesRegularExpression('/^\| People\s+\| C\s/m', $doc);
    }

    public function test_a_domain_with_files_and_tests_is_a_when_the_backend_is_a(): void
    {
        $doc = $this->generateDomains(
            ['People' => ['files' => ['app/Models/Client.php'], 'tests' => ['tests/Feature/Clientes/**']]],
            ['app/Models/Client.php', 'tests/Feature/Clientes/ClientesTest.php'],
        );

        $this->assertMatchesRegularExpression('/^\| People\s+\| A\s/m', $doc);
        $this->assertStringContainsString('1 files, 1 tests', $doc);
    }

    public function test_a_domain_with_files_and_tests_is_b_when_the_backend_is_not_a(): void
    {
        $doc = $this->generateDomains(
            ['People' => ['files' => ['app/Models/Client.php'], 'tests' => ['tests/Feature/Clientes/**']]],
            ['app/Models/Client.php', 'tests/Feature/Clientes/ClientesTest.php'],
            60.0,
        );

        $this->assertMatchesRegularExpression('/^\| People\s+\| B\s/m', $doc);
    }

    public function test_migrations_count_as_domain_files(): void
    {
        $doc = $this->generateDomains(
            ['Stock' => ['files' => ['database/migrations/*_create_products_table.php'], 'tests' => []]],
            ['database/migrations/2026_11_22_100006_create_products_table.php'],
        );

        $this->assertMatchesRegularExpression('/^\| Stock\s+\| C\s.*1 files/m', $doc);
    }

    public function test_patterns_follow_the_star_and_double_star_rules(): void
    {
        $files = ['app/Services/Stock/A.php', 'app/Services/Stock/Deep/B.php', 'app/Http/Requests/ClientRequest.php', 'app/Http/Requests/Sub/ClientRequest.php'];

        $deep = $this->generateDomains(['Stock' => ['files' => ['app/Services/Stock/**'], 'tests' => []]], $files);
        $shallow = $this->generateDomains(['People' => ['files' => ['app/Http/Requests/*Request.php'], 'tests' => []]], $files);

        $this->assertStringContainsString('2 files', $deep);
        $this->assertStringContainsString('1 files', $shallow);
    }

    public function test_the_checked_in_config_lists_all_eight_domains_with_patterns(): void
    {
        $config = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/scripts/quality-domains.json'), true);

        $this->assertSame(['People', 'Scheduling', 'Services', 'Stock', 'Payments', 'Costs', 'Expenses', 'Results'], array_keys($config));
        foreach ($config as $domain) {
            $this->assertNotEmpty($domain['files']);
            $this->assertNotEmpty($domain['tests']);
        }
    }

    /**
     * @param  array<string, array{files: list<string>, tests: list<string>}>  $config
     * @param  list<string>  $files
     */
    private function generateDomains(array $config, array $files, float $coverage = 90.0): string
    {
        return $this->generate(
            ['phpstan' => true, 'pint' => true, 'coverage' => $coverage],
            ['eslint' => true, 'tsc' => true],
            $config,
            $files,
        );
    }

    /**
     * @param  array<string, mixed>  $backend
     * @param  array<string, mixed>  $frontend
     * @param  array<string, mixed>  $config
     * @param  list<string>  $files
     */
    private function generate(array $backend, array $frontend, array $config = [], array $files = []): string
    {
        $dir = sys_get_temp_dir().'/quality-'.bin2hex(random_bytes(4));
        mkdir($dir.'/docs', 0777, true);
        mkdir($dir.'/scripts', 0777, true);
        copy(__DIR__.'/../../Fixtures/Quality/fresh/quality.md', $dir.'/docs/quality.md');
        file_put_contents($dir.'/scripts/quality-domains.json', json_encode($config === [] ? new \stdClass : $config));
        foreach ($files as $file) {
            @mkdir(dirname($dir.'/'.$file), 0777, true);
            file_put_contents($dir.'/'.$file, '');
        }
        file_put_contents($dir.'/results.json', json_encode(['backend' => $backend, 'frontend' => $frontend]));

        $process = new Process([PHP_BINARY, dirname(__DIR__, 3).'/scripts/generate-quality.php', $dir, '--results='.$dir.'/results.json']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $doc = (string) file_get_contents($dir.'/docs/quality.md');
        (new Process(['rm', '-rf', $dir]))->run();

        return $doc;
    }
}
