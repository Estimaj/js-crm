<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/quality-precommit.php in a throwaway git repo with fixture check results.
 */
final class QualityPrecommitTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        $this->repo = sys_get_temp_dir().'/quality-precommit-'.bin2hex(random_bytes(4));
        mkdir($this->repo.'/docs', 0777, true);
        mkdir($this->repo.'/scripts', 0777, true);
        copy(__DIR__.'/../../Fixtures/Quality/fresh/quality.md', $this->repo.'/docs/quality.md');
        file_put_contents($this->repo.'/scripts/quality-domains.json', '{}');
        file_put_contents($this->repo.'/results.json', json_encode([
            'backend' => ['phpstan' => true, 'pint' => true, 'coverage' => 85.0],
            'frontend' => ['eslint' => true, 'tsc' => true],
        ]));
        $this->git(['init', '-q']);
        $this->git(['add', 'docs', 'scripts']);
        $this->git(['-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-qm', 'init']);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->repo]))->run();
    }

    public function test_graded_code_regenerates_the_doc_and_stages_it_with_the_time_printed(): void
    {
        foreach (['app/Foo.php', 'resources/js/a.tsx', 'tests/FooTest.php', 'database/seeders/S.php'] as $file) {
            $process = $this->precommit($file);

            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            $this->assertStringContainsString('line coverage 85%', (string) file_get_contents($this->repo.'/docs/quality.md'), $file);
            $this->assertContains('docs/quality.md', $this->staged(), $file);
            $this->assertMatchesRegularExpression('/took \d+\.\ds/', $process->getOutput(), $file);
            $this->git(['checkout', '-q', 'HEAD', '--', 'docs/quality.md']);
        }
    }

    public function test_a_docs_only_commit_skips_regeneration(): void
    {
        $process = $this->precommit('docs/architecture.md,CLAUDE.md,package.json');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('skipped', $process->getOutput());
        $this->assertNotContains('docs/quality.md', $this->staged());
        $this->assertStringNotContainsString('line coverage 85%', (string) file_get_contents($this->repo.'/docs/quality.md'));
    }

    public function test_a_failing_generator_blocks_the_commit(): void
    {
        unlink($this->repo.'/scripts/quality-domains.json');

        $process = $this->precommit('app/Foo.php');

        $this->assertSame(1, $process->getExitCode());
    }

    private function precommit(string $files): Process
    {
        $process = new Process([
            PHP_BINARY, dirname(__DIR__, 3).'/scripts/quality-precommit.php', $this->repo,
            '--files='.$files, '--results='.$this->repo.'/results.json',
        ], null, $this->gitEnv());
        $process->run();

        return $process;
    }

    /** @return list<string> */
    private function staged(): array
    {
        return array_values(array_filter(explode("\n", $this->git(['diff', '--cached', '--name-only']))));
    }

    /**
     * Git hooks set GIT_INDEX_FILE and similar variables for the repository running the hook.
     * Point them at the throwaway repo, so the test never touches that repository's index.
     *
     * @return array<string, string>
     */
    private function gitEnv(): array
    {
        return [
            'GIT_DIR' => $this->repo.'/.git',
            'GIT_WORK_TREE' => $this->repo,
            'GIT_INDEX_FILE' => $this->repo.'/.git/index',
        ];
    }

    /** @param list<string> $args */
    private function git(array $args): string
    {
        $process = new Process(['git', ...$args], $this->repo, $this->gitEnv());
        $process->mustRun();

        return $process->getOutput();
    }
}
