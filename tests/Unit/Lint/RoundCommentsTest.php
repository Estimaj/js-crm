<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs the round-comment functions of scripts/implement-stack.sh against a fake GitHub CLI.
 */
final class RoundCommentsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/round-comments-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state', 0777, true);
        mkdir($this->dir.'/repo');
        file_put_contents($this->dir.'/gh', <<<'SH'
#!/bin/sh
echo "$@" >> "$FAKE_DIR/calls"
case "$1 $2" in
  "pr comment") cat "$7" > "$FAKE_DIR/posted.md"; echo "https://github.com/o/r/pull/7#issuecomment-4242" ;;
esac
SH);
        chmod($this->dir.'/gh', 0755);
        $this->git('init', '-q', '-b', 'main');
        $this->git('config', 'user.email', 't@t');
        $this->git('config', 'user.name', 't');
        $this->commit('README.md');
        $this->git('update-ref', 'refs/remotes/origin/main', 'HEAD');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    private function git(string ...$args): void
    {
        (new Process(['git', '-C', $this->dir.'/repo', ...$args], null, $this->gitEnv()))->mustRun();
    }

    /**
     * Git hooks set GIT_INDEX_FILE to the index of the repository running the hook. In a linked
     * worktree that is the real index, so pin git to the throwaway repo.
     *
     * @return array<string, string>
     */
    private function gitEnv(): array
    {
        return [
            'GIT_DIR' => $this->dir.'/repo/.git',
            'GIT_WORK_TREE' => $this->dir.'/repo',
            'GIT_INDEX_FILE' => $this->dir.'/repo/.git/index',
        ];
    }

    private function commit(string $file): void
    {
        if (! is_dir(dirname($this->dir.'/repo/'.$file))) {
            mkdir(dirname($this->dir.'/repo/'.$file), 0777, true);
        }
        file_put_contents($this->dir.'/repo/'.$file, uniqid());
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'x');
    }

    private function runSnippet(string $snippet): Process
    {
        $script = realpath(__DIR__.'/../../../scripts/implement-stack.sh');
        $p = new Process(['bash', '-c', "source $script; STATE_DIR={$this->dir}/state; WORKTREE={$this->dir}/repo; REPO=o/r; $snippet"], null, [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
        ] + $this->gitEnv());
        $p->run();

        return $p;
    }

    private function calls(): string
    {
        return (string) @file_get_contents($this->dir.'/calls');
    }

    public function test_a_backend_only_ticket_records_no_ui_files(): void
    {
        $this->commit('app/Services/Thing.php');
        $this->commit('database/migrations/x.php');
        $p = $this->runSnippet('post_start_comment 5 7 1 review pending "$(ui_files main)"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $body = (string) file_get_contents($this->dir.'/posted.md');
        $this->assertStringContainsString('## Review round 1', $body);
        $this->assertStringContainsString('Phase: review', $body);
        $this->assertStringContainsString('CI: pending', $body);
        $this->assertStringContainsString('UI files: none', $body);
    }

    public function test_changes_under_resources_controllers_or_routes_count_as_ui_files(): void
    {
        $this->commit('resources/js/pages/x.tsx');
        $this->commit('app/Http/Controllers/XController.php');
        $this->commit('routes/web.php');
        $this->commit('app/Models/Y.php');
        $this->runSnippet('post_start_comment 5 7 2 review pending "$(ui_files main)"');

        $body = (string) file_get_contents($this->dir.'/posted.md');
        $this->assertStringContainsString('## Review round 2', $body);
        $this->assertStringContainsString('UI files: yes', $body);
        $this->assertStringContainsString('resources/js/pages/x.tsx', $body);
        $this->assertStringContainsString('routes/web.php', $body);
        $this->assertStringContainsString('XController.php', $body);
        $this->assertStringNotContainsString('Models/Y.php', $body);
        $this->assertFileExists($this->dir.'/state/issue-5/round-2/start-comment-id');
    }

    public function test_the_round_ends_by_editing_only_the_start_comment_into_an_index(): void
    {
        file_put_contents($this->dir.'/reviewers.tsv', "Standards\tpass\thttps://x/c1\nSecurity\tchanges\thttps://x/c2\n");
        $p = $this->runSnippet('post_start_comment 5 7 1 review pending ""; finish_round 5 1 pass '.$this->dir.'/reviewers.tsv');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $patches = array_values(array_filter(explode("\n", $this->calls()), fn ($l) => str_contains($l, 'PATCH')));
        $this->assertCount(1, $patches);
        $this->assertStringContainsString('repos/o/r/issues/comments/4242', $patches[0]);
        $this->assertStringNotContainsString('DELETE', $this->calls());
    }

    public function test_a_comment_the_runner_did_not_create_is_never_edited(): void
    {
        $p = $this->runSnippet('post_start_comment 5 7 1 review pending ""; echo x > '.$this->dir.'/b.md; edit_comment 5 1 9999 '.$this->dir.'/b.md');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('refusing to edit comment 9999', $p->getErrorOutput());
        $this->assertStringNotContainsString('PATCH', $this->calls());
        $this->assertStringNotContainsString('9999', $this->calls());
    }

    public function test_the_index_has_one_linked_status_line_per_reviewer_and_the_final_ci(): void
    {
        file_put_contents($this->dir.'/reviewers.tsv', "Standards\tpass\thttps://x/c1\nSpec\tchanges\thttps://x/c2\n");
        $this->runSnippet('post_start_comment 5 7 1 review pending ""; finish_round 5 1 fail '.$this->dir.'/reviewers.tsv');

        $index = (string) file_get_contents($this->dir.'/state/issue-5/round-1/index.md');
        $this->assertStringContainsString('CI: fail', $index);
        $this->assertStringContainsString('- Standards: pass ([comment](https://x/c1))', $index);
        $this->assertStringContainsString('- Spec: changes ([comment](https://x/c2))', $index);
    }
}
