<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs the browser-check functions of scripts/implement-stack.sh against a fake worktree,
 * a fake stack, a fake GitHub CLI, a fake php and a fake claude. The fake claude is the
 * planning session when its prompt says so, and the review session otherwise.
 */
final class BrowserCheckTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/browser-check-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state/issue-5/round-1', 0777, true);
        mkdir($this->dir.'/repo/scripts', 0777, true);
        file_put_contents($this->dir.'/repo/.env', "APP_URL=http://localhost:8123\n");
        // The page plan the planning session wrote earlier in the round.
        file_put_contents($this->dir.'/state/issue-5/round-1/plan.json', '{"pages":[{"page":"obligations","path":"/obligations","reason":"changed"}]}');
        $this->script('gh', "echo \"\$@\" >> \"\$FAKE_DIR/calls\"\n[ \"\$2\" != comment ] || echo https://github.com/o/r/pull/7#issuecomment-4242\n");
        // The fake stack keeps a marker file while it is "up" and logs each call in order.
        $this->script('repo/scripts/stack-up.sh', <<<'SH'
echo "up $1" >> "$FAKE_DIR/events"
[ "$1" = preflight ] && { [ -z "$FAKE_PREFLIGHT_ERROR" ] || { echo "error: $FAKE_PREFLIGHT_ERROR" >&2; exit 1; }; exit 0; }
if [ "$1" = verify-login ]; then
    [ -z "$FAKE_VERIFY_ERROR" ] || { echo "error: $FAKE_VERIFY_ERROR" >&2; exit 1; }
    exit 0
fi
if [ "$1" = demo-data ]; then
    [ -z "$FAKE_DEMO_FAILS" ] || { echo "error: boom" >&2; exit 1; }
    exit 0
fi
[ -z "$FAKE_UP_FAILS" ] || { echo "error: boom" >&2; exit 1; }
touch "$FAKE_DIR/stack-is-up"
SH);
        $this->script('repo/scripts/stack-down.sh', <<<'SH'
echo "down $1" >> "$FAKE_DIR/events"
rm -f "$FAKE_DIR/stack-is-up"
[ -z "$FAKE_DOWN_FAILS" ] || exit 1
SH);
        // The fake claude records which session it was, what it was given and whether the stack was up.
        $this->script('claude', <<<'SH'
role=review
case "$2" in *"You are planning the UI/UX check"*) role=plan ;; esac
echo "$role" >> "$FAKE_DIR/events"
if [ -f "$FAKE_DIR/stack-is-up" ]; then echo up > "$FAKE_DIR/stack-at-$role"; else echo down > "$FAKE_DIR/stack-at-$role"; fi
echo "$2" > "$FAKE_DIR/prompt-$role"
echo "$REVIEW_HEADING" > "$FAKE_DIR/heading"
printf '%s' "$REVIEW_EXTRA_SECTIONS" > "$FAKE_DIR/extra"
echo "$REVIEW_SCREENSHOT_DIR" > "$FAKE_DIR/shots"
[ "$role" = plan ] || [ -z "$FAKE_REVIEWER_COMMITS" ] || { touch committed.txt; git add committed.txt; git commit -q -m sneaky; }
[ "$role" = plan ] || [ -z "$FAKE_REVIEWER_DIRTIES" ] || echo dirt > scratch.txt
[ -z "$FAKE_REVIEWER_FAILS" ] || exit 1
SH);
        // The fake php answers the route table, and the browser test: it writes one screenshot per state.
        $this->script('php', <<<'SH'
case "$*" in
  *route:list*) [ -z "$FAKE_ROUTES_FAIL" ] || { echo boom >&2; exit 1; }; echo '[]' ;;
  *dusk*)
    echo "dusk $DUSK_SCREENSHOT_STATE" >> "$FAKE_DIR/events"
    echo "$DUSK_ARTIFACTS_DIR" > "$FAKE_DIR/dusk-dir"
    mkdir -p "$DUSK_ARTIFACTS_DIR/screenshots"
    touch "$DUSK_ARTIFACTS_DIR/screenshots/$DUSK_SCREENSHOT_STATE-obligations-desktop.png"
    [ "${FAKE_DUSK_FAIL:-}" != "$DUSK_SCREENSHOT_STATE" ] || exit 1
    ;;
  *) echo '[]' ;;
esac
SH);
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
                'FAKE_VERIFY_ERROR' => '',
                'FAKE_DOWN_FAILS' => '',
                'FAKE_DEMO_FAILS' => '',
                'FAKE_DUSK_FAIL' => '',
                'FAKE_ROUTES_FAIL' => '',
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

    public function test_with_green_ci_both_states_run_the_stack_is_up_for_the_review_and_stops_after_it(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        // A stop first clears any stack left by an earlier run, so the first start is empty.
        $this->assertSame(['down stop', 'up ', 'up verify-login', 'dusk empty', 'up demo-data', 'dusk demo', 'review', 'review', 'down stop'], $this->events());
        $this->assertSame("up\n", $this->file('stack-at-review'));
        $this->assertFileDoesNotExist($this->dir.'/stack-is-up');
        $this->assertSame("ran: empty and demo states\n", $this->round('browser-check'));
        $this->assertFileExists($this->dir.'/state/issue-5/round-1/screenshots/empty-obligations-desktop.png');
        $this->assertFileExists($this->dir.'/state/issue-5/round-1/screenshots/demo-obligations-desktop.png');
    }

    public function test_the_review_is_told_what_ran_where_the_screenshots_are_and_that_it_runs_no_browser_test(): void
    {
        $this->snippet('uiux_review 5 7 1 main pass ""');
        $prompt = $this->file('prompt-review');

        $this->assertStringContainsString('Browser check: ran: empty and demo states', $prompt);
        $this->assertStringContainsString($this->dir.'/state/issue-5/round-1/screenshots', $prompt);
        $this->assertStringContainsString('named <state>-<page>-<width>.png', $prompt);
        $this->assertStringNotContainsString('php artisan dusk', $prompt);
        $this->assertSame($this->dir.'/state/issue-5/round-1/screenshots', trim($this->file('shots')));
    }

    public function test_with_a_plan_the_review_is_pointed_at_the_planning_report_for_the_pages_left_out(): void
    {
        $this->snippet('uiux_review 5 7 1 main pass ""');
        $prompt = $this->file('prompt-review');

        $this->assertStringContainsString('The page plan is in '.$this->dir.'/state/issue-5/round-1/plan.json', $prompt);
        $this->assertStringContainsString("The planning session's report is in ".$this->dir.'/state/issue-5/round-1/uiux-plan.log', $prompt);
        $this->assertStringContainsString('the pages it left out', $prompt);
    }

    public function test_each_pass_gets_its_own_state_and_artifacts_folder(): void
    {
        $this->snippet('uiux_review 5 7 1 main pass ""');

        $this->assertSame($this->dir.'/state/issue-5/round-1', trim($this->file('dusk-dir')));
        $this->assertFileExists($this->dir.'/state/issue-5/round-1/dusk-empty.log');
        $this->assertFileExists($this->dir.'/state/issue-5/round-1/dusk-demo.log');
    }

    public function test_the_planning_prompt_asks_for_pages_only(): void
    {
        $this->snippet('run_uiux_plan 5 7 1 main');
        $prompt = $this->file('prompt-plan');

        $this->assertStringContainsString('List pages only', $prompt);
        $this->assertStringContainsString('a plan that has either is rejected', $prompt);
        $this->assertStringNotContainsString('waitForText', $prompt);
    }

    public function test_the_app_is_stopped_even_when_the_review_fails(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_REVIEWER_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        // The stack is up for the review and stopped after it, so a failing review cannot leave it up.
        $this->assertSame("up\n", $this->file('stack-at-review'));
        $this->assertSame(['down stop', 'up ', 'up verify-login', 'dusk empty', 'up demo-data', 'dusk demo', 'review', 'review', 'down stop'], $this->events());
        $this->assertFileDoesNotExist($this->dir.'/stack-is-up');
    }

    public function test_with_ci_not_green_there_is_no_app_and_the_review_says_why(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main fail ""');
        $prompt = $this->file('prompt-review');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['review', 'review'], $this->events());
        $this->assertSame("down\n", $this->file('stack-at-review'));
        $this->assertStringContainsString('The app is not running', $prompt);
        $this->assertStringContainsString('why there are no screenshots: CI is fail', $prompt);
        $this->assertStringNotContainsString('php artisan dusk', $prompt);
        $this->assertSame("skipped, CI is fail\n", $this->round('browser-check'));
    }

    public function test_a_failed_preflight_skips_the_app_and_the_review_says_why(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass "Docker is not running."');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['review', 'review'], $this->events());
        $this->assertStringContainsString('Docker is not running.', $this->file('prompt-review'));
        $this->assertSame("skipped, preflight failed: Docker is not running.\n", $this->round('browser-check'));
    }

    public function test_a_stack_whose_assets_return_404_fails_the_preflight_and_the_review_runs_read_only(): void
    {
        $msg = 'The login page needs http://localhost:8123/build/assets/app.js, which returned 404.';
        $p = $this->snippet('post_start_comment 5 7 1 review pending "resources/js/app.tsx" "waits for CI"; uiux_review 5 7 1 main pass ""', ['FAKE_VERIFY_ERROR' => $msg]);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        // The start comment is edited to state the missing asset.
        $this->assertStringContainsString("- Browser check: skipped, preflight failed: $msg", $this->round('start-comment.md'));
        $this->assertStringContainsString('comments/4242', $this->file('calls'));
        // The stack is stopped, no browser test runs and the review goes on.
        $this->assertSame(['down stop', 'up ', 'up verify-login', 'down stop', 'review', 'review'], $this->events());
        $this->assertSame("down\n", $this->file('stack-at-review'));
        $this->assertSame("skipped, preflight failed: $msg\n", $this->round('browser-check'));
        $this->assertStringContainsString('/build/assets/app.js', $this->file('prompt-review'));
        $this->assertStringContainsString('The app is not running', $this->file('prompt-review'));
    }

    public function test_a_selenium_container_that_does_not_answer_skips_the_baseline_passes_as_an_environment_fault(): void
    {
        $msg = 'Environment fault: the Selenium container does not answer at http://localhost:4444. Start selenium/standalone-chrome on that port; the browser passes are skipped.';
        $p = $this->snippet('pre=$(browser_preflight) || true; uiux_review 5 7 1 main pass "$pre"', ['FAKE_PREFLIGHT_ERROR' => $msg]);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        // No stack start and no Dusk pass: only the preflight and the reviewers run.
        $this->assertSame(['up preflight', 'review', 'review'], $this->events());
        $this->assertSame("skipped, preflight failed: $msg\n", $this->round('browser-check'));
    }

    public function test_a_failed_preflight_does_not_send_the_implementer_back(): void
    {
        $p = $this->snippet('f=$(mktemp); printf "Standards\tpass\turl\n" > "$f"; retry_needs_fix pass 0 "$f"');

        $this->assertSame("0\n", $p->getOutput());
    }

    public function test_a_stack_that_fails_to_start_is_stopped_and_the_review_runs_without_screenshots(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_UP_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['down stop', 'up ', 'down stop', 'review', 'review'], $this->events());
        $this->assertStringContainsString('The app is not running', $this->file('prompt-review'));
        $this->assertStringContainsString('skipped, the app did not start', $this->round('browser-check'));
    }

    public function test_a_stack_that_will_not_stop_is_reported(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_DOWN_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode());
        $this->assertStringContainsString('could not stop the stack', $p->getErrorOutput());
        $this->assertStringContainsString('the stack did not stop', $this->round('browser-check'));
    }

    public function test_a_failed_empty_pass_is_reported_and_the_populated_pass_still_runs(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_DUSK_FAIL' => 'empty']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertContains('dusk demo', $this->events());
        $this->assertSame(
            "partly ran: empty failed (log: {$this->dir}/state/issue-5/round-1/dusk-empty.log); demo ok\n",
            $this->round('browser-check'),
        );
        $events = $this->events();
        $this->assertSame(['review', 'down stop'], array_slice($events, -2));
    }

    public function test_a_demo_data_that_does_not_load_skips_the_populated_pass(): void
    {
        $p = $this->snippet('uiux_review 5 7 1 main pass ""', ['FAKE_DEMO_FAILS' => '1']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['down stop', 'up ', 'up verify-login', 'dusk empty', 'up demo-data', 'down stop', 'review', 'review'], $this->events());
        $this->assertStringContainsString('partly ran: empty ok; demo not run, the demo data did not load', $this->round('browser-check'));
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
        $prompt = $this->file('prompt-review');

        $this->assertSame("## Round 1: UI/UX\n", $this->file('heading'));
        $this->assertSame("Understanding\nPages left out", $this->file('extra'));
        $this->assertStringContainsString('Line 1: ## Round 1: UI/UX', $prompt);
        $this->assertStringContainsString('what you understood the change to be', $prompt);
        $this->assertStringContainsString('what a person needs to confirm', $prompt);
        $this->assertStringContainsString('every page the plan left out', $prompt);
        $this->assertStringContainsString('how you checked it anyway', $prompt);
        $this->assertStringContainsString('Verdict: pass', $prompt);
    }

    public function test_standards_needs_a_glossary_section_and_the_others_no_extra_sections(): void
    {
        $this->snippet('run_reviewer 5 7 1 main Standards');

        $this->assertSame('Glossary', $this->file('extra'));
        $this->assertSame("## Round 1: Standards\n", $this->file('heading'));

        $this->snippet('run_reviewer 5 7 1 main Spec');

        $this->assertSame('', $this->file('extra'));
        $this->assertSame("## Round 1: Spec\n", $this->file('heading'));
    }

    public function test_the_planning_session_runs_alone_and_writes_its_prompt_without_a_browser(): void
    {
        $p = $this->snippet('run_uiux_plan 5 7 1 main');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['plan'], $this->events());
        $this->assertStringContainsString('Do not post a comment', $this->file('prompt-plan'));
        $this->assertStringNotContainsString('dusk', implode("\n", $this->events()));
    }

    public function test_a_plan_still_being_written_is_waited_for_before_the_passes(): void
    {
        $p = $this->snippet(<<<'SH'
rm -f "$(round_dir 5 1)/plan.json"
(sleep 1; printf '{"pages":[{"page":"obligations","path":"/obligations","reason":"changed"}]}' > "$(round_dir 5 1)/plan.json") &
UIUX_PLAN_PID=$!
uiux_review 5 7 1 main pass ""
SH);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("ran: empty and demo states\n", $this->round('browser-check'));
        $this->assertContains('dusk empty', $this->events());
    }

    public function test_without_a_page_plan_the_app_is_not_started_and_the_review_runs_on_the_code(): void
    {
        unlink($this->dir.'/state/issue-5/round-1/plan.json');

        $p = $this->snippet('uiux_review 5 7 1 main pass ""');
        $prompt = $this->file('prompt-review');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        // No stack and no browser test, but a review session, so the round gets a UI/UX comment.
        $this->assertSame(['review', 'review'], $this->events());
        $this->assertStringStartsWith('skipped, no page plan', $this->round('browser-check'));
        $this->assertStringContainsString('There is no page plan', $prompt);
        $this->assertStringNotContainsString('The page plan is in', $prompt);
        $this->assertStringNotContainsString("The planning session's report is in", $prompt);
        $this->assertStringContainsString('why there are no screenshots: the planning session wrote no page plan', $prompt);
        $this->assertSame('', trim($this->file('shots')));
    }

    public function test_without_a_page_plan_the_round_gets_a_uiux_row_from_the_review(): void
    {
        unlink($this->dir.'/state/issue-5/round-1/plan.json');
        $round = $this->dir.'/state/issue-5/round-1';
        // The review posts its comment, as post-review-comment.sh would.
        $this->script('claude', <<<SH
printf '## Round 1: UI/UX\\n\\nVerdict: unverified the dialog\\n' > $round/uiux-comment.md
echo https://github.com/o/r/pull/7#issuecomment-1 > $round/uiux-comment-url
SH);

        $p = $this->snippet('uiux_review 5 7 1 main pass ""; collect_reviewers 5 1 1; tail -n 1 "$(round_dir 5 1)/reviewers.tsv"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame("UI/UX\tunverified the dialog\thttps://github.com/o/r/pull/7#issuecomment-1\n", $p->getOutput());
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
