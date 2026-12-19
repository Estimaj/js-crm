<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Lint\Concerns\RepoTemplate;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * The shared template that RunnerSandbox::makeRepo copies. Each copy must be a repository of its own: a change made in
 * one copy is not visible in another copy or in the template, and a test never writes to the template.
 */
final class RepoTemplateTest extends TestCase
{
    use RunnerSandbox;

    protected function setUp(): void
    {
        $this->sandboxUp('repo-template');
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    /** What a test could change in a repository: its HEAD, its refs, its index and its working tree. */
    private function stateOf(string $repo): string
    {
        return implode("\n", [
            'HEAD='.$this->git($repo, 'rev-parse', 'HEAD'),
            'refs='.$this->git($repo, 'for-each-ref', '--format=%(refname) %(objectname)'),
            'status='.$this->git($repo, 'status', '--porcelain'),
            'staged='.$this->git($repo, 'diff', '--cached', '--name-only'),
        ]);
    }

    public function test_a_copy_is_a_repository_with_origin_main_and_the_template_commit(): void
    {
        $copy = $this->tmp.'/copy';
        $this->makeRepo($copy);

        $this->assertSame($this->git(RepoTemplate::path(), 'rev-parse', 'HEAD'), $this->git($copy, 'rev-parse', 'HEAD'));
        $this->assertSame($this->git($copy, 'rev-parse', 'main'), $this->git($copy, 'rev-parse', 'origin/main'));
        $this->assertSame($copy, $this->git($copy, 'remote', 'get-url', 'origin'), 'origin points at the copy, not at the template');
        $this->assertSame('', $this->git($copy, 'status', '--porcelain'));
    }

    public function test_a_change_in_one_copy_is_not_seen_by_another_copy_or_by_the_template(): void
    {
        $template = RepoTemplate::path();
        $templateBefore = $this->stateOf($template);
        $a = $this->tmp.'/a';
        $b = $this->tmp.'/b';
        $this->makeRepo($a);
        $this->makeRepo($b);
        $bBefore = $this->stateOf($b);

        file_put_contents($a.'/change.txt', 'only in a');
        $this->git($a, 'add', '-A');
        $this->git($a, 'commit', '-q', '-m', 'change in a');
        $this->git($a, 'update-ref', 'refs/heads/feature', 'HEAD');
        file_put_contents($a.'/untracked.txt', 'dirty');

        $this->assertNotSame($this->git($a, 'rev-parse', 'HEAD'), $this->git($b, 'rev-parse', 'HEAD'));
        $this->assertSame($bBefore, $this->stateOf($b), 'copy b has the same HEAD, refs, index and tree as before');
        $this->assertFileDoesNotExist($b.'/change.txt');
        $this->assertSame($templateBefore, $this->stateOf($template), 'the template is unchanged');
        $this->assertFileDoesNotExist($template.'/change.txt');
    }

    public function test_the_template_is_built_once_per_process_and_has_no_remote_or_local_changes(): void
    {
        $template = RepoTemplate::path();

        $this->assertSame($template, RepoTemplate::path());
        $this->assertSame('', $this->git($template, 'status', '--porcelain'));
        $this->assertSame('', $this->git($template, 'remote'), 'the template has no remote of its own');
        $this->assertSame($this->git($template, 'rev-parse', 'HEAD'), $this->git($template, 'rev-parse', 'origin/main'));
    }
}
