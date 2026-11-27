<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs the browser-check functions of scripts/implement-stack.sh against a fake worktree,
 * a fake stack, a fake GitHub CLI and a fake claude.
 */
final class BrowserCheckTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/browser-check-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state', 0777, true);
        mkdir($this->dir.'/repo/scripts', 0777, true);
        file_put_contents($this->dir.'/repo/.env', "APP_URL=http://localhost:8123\n");
        $this->script('gh', "echo \"\$@\" >> \"\$FAKE_DIR/calls\"\n[ \"\$2\" != comment ] || echo https://github.com/o/r/pull/7#issuecomment-4242\n");
        // The fake stack keeps a marker file while it is "up" and logs each call in order.
        $this->script('repo/scripts/stack-up.sh', <<<'SH'
echo "up $1" >> "$FAKE_DIR/events"
[ "$1" = preflight ] && { [ -z "$FAKE_PREFLIGHT_ERROR" ] || { echo "error: $FAKE_PREFLIGHT_ERROR" >&2; exit 1; }; exit 0; }
[ -z "$FAKE_UP_FAILS" ] || { echo "error: boom" >&2; exit 1; }
touch "$FAKE_DIR/stack-is-up"
SH);
        $this->script('repo/scripts/stack-down.sh', <<<'SH'
echo "down $1" >> "$FAKE_DIR/events"
rm -f "$FAKE_DIR/stack-is-up"
[ -z "$FAKE_DOWN_FAILS" ] || exit 1
SH);
        // The fake reviewer records what it was given, whether the stack was up, then misbehaves on request.
        $this->script('claude', <<<'SH'
if [ -f "$FAKE_DIR/stack-is-up" ]; then echo up > "$FAKE_DIR/stack-at-review"; else echo down > "$FAKE_DIR/stack-at-review"; fi
echo "review" >> "$FAKE_DIR/events"
echo "$DUSK_ARTIFACTS_DIR" > "$FAKE_DIR/dusk-dir"
echo "$REVIEW_HEADING" > "$FAKE_DIR/heading"
printf '%s' "$REVIEW_EXTRA_SECTIONS" > "$FAKE_DIR/extra"
echo "$2" > "$FAKE_DIR/prompt"
[ -z "$FAKE_REVIEWER_COMMITS" ] || { touch committed.txt; git add committed.txt; git commit -q -m sneaky; }
[ -z "$FAKE_REVIEWER_DIRTIES" ] || echo dirt > scratch.txt
[ -z "$FAKE_REVIEWER_FAILS" ] || exit 1
SH);
        $this->script('php', "echo '[]'\n");
        $this->git('init', '-q', '-b', 'main');
        $this->git('config', 'user.email', 't@t');
        $this->git('config', 'user.name', 't');
        file_put_contents($this->dir.'/repo/README.md', 'x');
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'x');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    private function script(string $name, string $body): void
    {
        file_put_contents($this->dir.'/'.$name, "#!/bin/sh\n".$body);
        chmod($this->dir.'/'.$name, 0755);
    }

    private function git(string ...$args): void
    {
        (new Process(['git', '-C', $this->dir.'/repo', ...$args], null, $this->gitEnv()))->mustRun();
    }

    /** @return array<string, string> */
    private function gitEnv(): array
    {
        return [
            'GIT_DIR' => $this->dir.'/repo/.git',
            'GIT_WORK_TREE' => $this->dir.'/repo',
            'GIT_INDEX_FILE' => $this->dir.'/repo/.git/index',
        ];
    }

    /** @param array<string, string> $env */
    private function snippet(string $snippet, array $env = []): Process
    {
        $root = (string) realpath(__DIR__.'/../../..');
        $p = new Process(['bash', '-c', "source $root/scripts/implement-stack.sh; STATE_DIR={$this->dir}/state; WORKTREE={$this->dir}/repo; REPO=o/r; "
            ."load_reviewers $root; ".$snippet], null, $env + [
                'PATH' => $this->dir.':'.getenv('PATH'),
                'FAKE_DIR' => $this->dir,
                'FAKE_PREFLIGHT_ERROR' => '',
                'FAKE_UP_FAILS' => '',
                'FAKE_DOWN_FAILS' => '',
                'FAKE_REVIEWER_COMMITS' => '',
                'FAKE_REVIEWER_DIRTIES' => '',
                'FAKE_REVIEWER_FAILS' => '',
            ] + $this->gitEnv());
        $p->run();

        return $p;
    }

    private function round(string $file): string
    {
        return (string) @file_get_contents($this->dir.'/state/issue-5/round-1/'.$file);
    }

    private function file(string $name): string
    {
        return (string) @file_get_contents($this->dir.'/'.$name);
    }

    /** @return list<string> */
    private function events(): array
    {
        return array_values(array_filter(explode("\n", $this->file('events'))));
    }

    public function test_with_green_ci_the_app_is_up_for_the_reviewer_and_stopped_right_after(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['up ', 'review', 'down stop'], $this->events());
        $this->assertSame("up\n", $this->file('stack-at-review'));
        $this->assertFileDoesNotExist($this->dir.'/stack-is-up');
        $this->assertSame("ran\n", $this->round('browser-check'));
    }

    public function test_the_reviewer_is_told_where_the_app_is_how_to_run_the_browser_test_and_where_files_go(): void
    {
        $this->snippet('uiux_review 5 7 1 main pass ""');
        $prompt = $this->file('prompt');

        $this->assertStringContainsString('running at http://localhost:8123', $prompt);
        $this->assertStringContainsString('php artisan dusk tests/Browser/PageScreenshotsTest.php', $prompt);
        $this->assertSame($this->dir.'/state/issue-5/round-1', trim($this->file('dusk-dir')));
    }

    public function test_the_app_is_stopped_even_when_the_reviewer_fails(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_REVIEWER_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['up ', 'review', 'down stop'], $this->events());
        $this->assertFileDoesNotExist($this->dir.'/stack-is-up');
    }

    public function test_with_ci_not_green_there_is_no_app_and_the_comment_must_say_why(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main fail ""');
        $prompt = $this->file('prompt');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['review'], $this->events());
        $this->assertSame("down\n", $this->file('stack-at-review'));
        $this->assertStringContainsString('The app is not running', $prompt);
        $this->assertStringContainsString('why there are no screenshots: CI is fail', $prompt);
        $this->assertStringNotContainsString('php artisan dusk', $prompt);
        $this->assertSame("skipped, CI is fail\n", $this->round('browser-check'));
    }

    public function test_a_failed_preflight_skips_the_app_and_the_reviewer_says_why(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass "Docker is not running."');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['review'], $this->events());
        $this->assertStringContainsString('Docker is not running.', $this->file('prompt'));
        $this->assertSame("skipped, preflight failed: Docker is not running.\n", $this->round('browser-check'));
    }

    public function test_a_stack_that_fails_to_start_is_still_stopped_and_the_reviewer_runs_without_it(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_UP_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['up ', 'review', 'down stop'], $this->events());
        $this->assertStringContainsString('The app is not running', $this->file('prompt'));
        $this->assertStringContainsString('skipped, the app did not start', $this->round('browser-check'));
    }

    public function test_a_stack_that_will_not_stop_is_reported(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_DOWN_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode());
        $this->assertStringContainsString('could not stop the stack', $p->getErrorOutput());
        $this->assertStringContainsString('the stack did not stop', $this->round('browser-check'));
    }

    public function test_the_preflight_message_is_the_last_error_line_on_one_line(): void
    {
        $p = $this->snippet('browser_preflight || echo " [$?]"', ['FAKE_PREFLIGHT_ERROR' => 'Docker is not running.']);

        $this->assertSame('Docker is not running. [1]', trim($p->getOutput()));
        $this->assertSame(['up preflight'], $this->events());
    }

    public function test_a_passing_preflight_prints_nothing(): void
    {
        $p = $this->snippet('browser_preflight; echo "[$?]"');

        $this->assertSame('[0]', trim($p->getOutput()));
    }

    public function test_the_browser_check_leaves_the_branch_and_its_commits_unchanged(): void
    {
        $head = trim((new Process(['git', '-C', $this->dir.'/repo', 'rev-parse', 'HEAD'], null, $this->gitEnv()))->mustRun()->getOutput());

        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_REVIEWER_COMMITS' => '1', 'FAKE_REVIEWER_DIRTIES' => '1']);

        $after = trim((new Process(['git', '-C', $this->dir.'/repo', 'rev-parse', 'HEAD'], null, $this->gitEnv()))->mustRun()->getOutput());
        $status = (new Process(['git', '-C', $this->dir.'/repo', 'status', '--porcelain'], null, $this->gitEnv()))->mustRun()->getOutput();
        $this->assertSame($head, $after);
        $this->assertSame('', $status);
        $this->assertStringContainsString('changed the branch', $p->getErrorOutput());
        $this->assertStringContainsString('the runner restored it', $this->round('browser-check'));
    }

    public function test_a_clean_run_leaves_the_branch_alone_without_a_warning(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""');

        $this->assertStringNotContainsString('changed the branch', $p->getErrorOutput());
    }

    public function test_the_comment_is_headed_with_the_round_and_the_name_and_needs_the_understanding_and_left_out_sections(): void
    {
        $this->snippet('uiux_review 5 7 1 main pass ""');
        $prompt = $this->file('prompt');

        $this->assertSame("## Round 1: UI/UX\n", $this->file('heading'));
        $this->assertSame("Understanding\nPages left out", $this->file('extra'));
        $this->assertStringContainsString('Line 1: ## Round 1: UI/UX', $prompt);
        $this->assertStringContainsString('what you understood the change to be', $prompt);
        $this->assertStringContainsString('what a person needs to confirm', $prompt);
        $this->assertStringContainsString('every page you left out', $prompt);
        $this->assertStringContainsString('how you checked it anyway', $prompt);
        $this->assertStringContainsString('Verdict: pass', $prompt);
    }

    public function test_the_other_reviewers_get_no_extra_sections(): void
    {
        $this->snippet('run_reviewer 5 7 1 main Standards');

        $this->assertSame('', $this->file('extra'));
        $this->assertSame("## Round 1: Standards\n", $this->file('heading'));
    }

    public function test_the_start_comment_states_a_failed_preflight_and_the_index_keeps_it(): void
    {
        $p = $this->snippet(<<<'SH'
post_start_comment 5 7 1 review pending "resources/js/app.tsx" "skipped, preflight failed: Docker is not running."
echo "skipped, preflight failed: Docker is not running." > "$(round_dir 5 1)/browser-check"
printf 'Standards\tpass\thttps://x\n' > "$(round_dir 5 1)/reviewers.tsv"
finish_round 5 1 pass "$(round_dir 5 1)/reviewers.tsv"
SH);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('- Browser check: skipped, preflight failed: Docker is not running.', $this->round('start-comment.md'));
        $this->assertStringContainsString('- Browser check: skipped, preflight failed: Docker is not running.', $this->round('index.md'));
    }

    public function test_a_ticket_without_ui_files_has_no_browser_line_and_no_uiux_row(): void
    {
        $p = $this->snippet(<<<'SH'
start_comment_body 1 review pending ""
collect_reviewers 5 1 0
cat "$(round_dir 5 1)/reviewers.tsv"
SH);

        $this->assertStringContainsString('- UI files: none', $p->getOutput());
        $this->assertStringNotContainsString('Browser check', $p->getOutput());
        $this->assertStringNotContainsString('UI/UX', $p->getOutput());
    }

    public function test_the_uiux_reviewer_gets_its_own_row_in_the_index_when_it_ran(): void
    {
        $this->snippet('mkdir -p "$(round_dir 5 1)"; echo "https://github.com/o/r/pull/7#issuecomment-9" > "$(round_dir 5 1)/uiux-comment-url"; '
            ."printf '## Round 1: UI/UX\\n\\n### Passed\\nx\\n\\nVerdict: changes\\n' > \"\$(round_dir 5 1)/uiux-comment.md\"");
        $p = $this->snippet('collect_reviewers 5 1 1; cat "$(round_dir 5 1)/reviewers.tsv"');

        $rows = explode("\n", trim($p->getOutput()));
        $this->assertCount(4, $rows);
        $this->assertMatchesRegularExpression('#^UI/UX\tchanges\thttps://#', $rows[3]);
    }
}
