<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/post-review-comment.sh and the reviewer functions of scripts/implement-stack.sh
 * against a fake GitHub CLI and a fake claude.
 */
final class ReviewerCommentsTest extends TestCase
{
    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        $this->root = (string) realpath(__DIR__.'/../../..');
        $this->dir = sys_get_temp_dir().'/reviewer-comments-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state', 0777, true);
        file_put_contents($this->dir.'/gh', <<<'SH'
#!/bin/sh
echo "$@" >> "$FAKE_DIR/calls"
case "$1 $2" in
  "pr comment")
    n=$(wc -l < "$FAKE_DIR/calls" | tr -d ' ')
    echo "https://github.com/o/r/pull/7#issuecomment-90$n" ;;
esac
SH);
        // A fake reviewer posts the body that the test places in $FAKE_BODY_DIR/<name>.md, if any.
        file_put_contents($this->dir.'/claude', <<<'SH'
#!/bin/sh
key=$(echo "$REVIEW_HEADING" | sed 's/^## Round [0-9]*: //' | tr '[:upper:]' '[:lower:]')
if [ -f "$FAKE_DIR/bodies/$key.md" ]; then
  body="${REVIEW_URL_FILE%-url}.md"
  cp "$FAKE_DIR/bodies/$key.md" "$body"
  "$FAKE_ROOT/scripts/post-review-comment.sh" "$body"
fi
SH);
        chmod($this->dir.'/gh', 0755);
        chmod($this->dir.'/claude', 0755);
        mkdir($this->dir.'/bodies');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    /** @return array<string, string> */
    private function env(): array
    {
        return [
            'PATH' => $this->dir.':'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
            'FAKE_ROOT' => $this->root,
            'REVIEW_REPO' => 'o/r',
            'REVIEW_PR' => '7',
            'REVIEW_BODY_DIR' => $this->dir,
            'REVIEW_HEADING' => '## Round 1: Standards',
            'REVIEW_URL_FILE' => $this->dir.'/url',
        ];
    }

    private function body(string $heading = '## Round 1: Standards', string $verdict = 'Verdict: pass'): string
    {
        $glossary = str_ends_with($heading, ': Standards') ? "### Glossary\nNothing.\n\n" : '';
        $records = str_ends_with($heading, ': UI/UX') ? "### Records created\nNothing.\n\n" : '';

        return "$heading\n\n### Passed\nTests.\n\n### Failed\nNothing.\n\n### Wrong\nNothing.\n\n### Right\nLayout.\n\n$glossary$records$verdict\n";
    }

    private function post(string $body, ?array $env = null): Process
    {
        file_put_contents($this->dir.'/body.md', $body);
        $p = new Process([$this->root.'/scripts/post-review-comment.sh', $this->dir.'/body.md'], null, $env ?? $this->env());
        $p->run();

        return $p;
    }

    private function calls(): string
    {
        return (string) @file_get_contents($this->dir.'/calls');
    }

    private function snippet(string $snippet): Process
    {
        $script = $this->root.'/scripts/implement-stack.sh';
        $p = new Process(['bash', '-c', "source $script; STATE_DIR={$this->dir}/state; WORKTREE={$this->dir}; REPO=o/r; "
            .'load_reviewers '.$this->root.'; '.$snippet], null, $this->env());
        $p->run();

        return $p;
    }

    public function test_a_complete_comment_is_posted_once_and_its_url_is_kept(): void
    {
        $p = $this->post($this->body());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('pr comment 7 --repo o/r --body-file', $this->calls());
        $this->assertStringContainsString('issuecomment-', (string) file_get_contents($this->dir.'/url'));
    }

    /** @param  array<string, int>  $images file name => size in bytes */
    private function screenshots(array $images): string
    {
        $shots = $this->dir.'/shots';
        mkdir($shots, 0777, true);

        foreach ($images as $name => $size) {
            file_put_contents($shots.'/'.$name, str_repeat('x', $size));
        }

        return $shots;
    }

    public function test_each_screenshot_is_attached_to_the_comment_one_per_page_and_width(): void
    {
        $shots = $this->screenshots([
            'clients-index-desktop.png' => 10, 'clients-index-phone.png' => 10,
            'sign-in-desktop.png' => 10,
        ]);

        $p = $this->post($this->body('## Round 1: UI/UX'), ['REVIEW_SCREENSHOT_DIR' => $shots, 'REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString("--attach $shots/clients-index-desktop.png", $this->calls());
        $this->assertStringContainsString("--attach $shots/clients-index-phone.png", $this->calls());
        $this->assertStringNotContainsString('sign-in', $this->calls());
        $this->assertSame(1, substr_count($this->calls(), 'pr comment'));
        $this->assertStringNotContainsString('pr edit', $this->calls());
    }

    public function test_an_image_over_10_mb_is_not_attached_and_the_comment_names_it(): void
    {
        $shots = $this->screenshots([
            'big-page-desktop.png' => 10 * 1024 * 1024 + 1, 'big-page-phone.png' => 10 * 1024 * 1024,
        ]);
        file_put_contents($this->dir.'/gh', <<<'SH'
#!/bin/sh
echo "$@" >> "$FAKE_DIR/calls"
while [ $# -gt 0 ]; do [ "$1" = --body-file ] && cp "$2" "$FAKE_DIR/posted.md"; shift; done
echo "https://github.com/o/r/pull/7#issuecomment-901"
SH);
        $original = $this->body('## Round 1: UI/UX', 'Verdict: changes');

        $p = $this->post($original, ['REVIEW_SCREENSHOT_DIR' => $shots, 'REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('big-page-desktop.png', $this->calls());
        $this->assertStringContainsString("--attach $shots/big-page-phone.png", $this->calls());
        $posted = (string) file_get_contents($this->dir.'/posted.md');
        $this->assertStringContainsString('- big-page-desktop.png', $posted);
        $this->assertStringNotContainsString('big-page-phone.png', $posted);
        $this->assertStringEndsWith("Verdict: changes\n", $posted);
        $this->assertSame($original, file_get_contents($this->dir.'/body.md'));
    }

    public function test_a_dry_run_keeps_the_body_and_the_images_in_a_folder_and_calls_no_gh(): void
    {
        $shots = $this->screenshots(['clients-index-desktop.png' => 10, 'clients-index-phone.png' => 10, 'sign-in-phone.png' => 10]);
        $dry = $this->dir.'/dry';

        $p = $this->post($this->body('## Round 1: UI/UX'), ['REVIEW_DRY_RUN_DIR' => $dry, 'REVIEW_SCREENSHOT_DIR' => $shots, 'REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('', $this->calls());
        $this->assertSame($this->body('## Round 1: UI/UX'), file_get_contents($dry.'/comment.md'));
        $this->assertFileExists($dry.'/attachments/clients-index-desktop.png');
        $this->assertFileExists($dry.'/attachments/clients-index-phone.png');
        $this->assertFileDoesNotExist($dry.'/attachments/sign-in-phone.png');
        $this->assertSame($dry."/comment.md\n", file_get_contents($this->dir.'/url'));
    }

    public function test_a_dry_run_still_refuses_a_bad_comment_and_a_second_post(): void
    {
        $env = ['REVIEW_DRY_RUN_DIR' => $this->dir.'/dry'] + $this->env();

        $bad = $this->post("## Round 1: Standards\n\nnothing\n", $env);
        $this->assertNotSame(0, $bad->getExitCode());
        $this->assertFileDoesNotExist($this->dir.'/dry/comment.md');

        $this->assertSame(0, $this->post($this->body(), $env)->getExitCode());
        $this->assertNotSame(0, $this->post($this->body(), $env)->getExitCode());
    }

    public function test_without_a_screenshot_folder_nothing_is_attached(): void
    {
        $this->post($this->body());

        $this->assertStringNotContainsString('--attach', $this->calls());
    }

    public function test_only_the_uiux_reviewer_with_the_app_running_gets_a_screenshot_folder(): void
    {
        $this->fakePhp("echo '[]'\n");
        file_put_contents($this->dir.'/claude', "#!/bin/sh\necho \"[\$REVIEW_HEADING] \$REVIEW_SCREENSHOT_DIR\" >> \"\$FAKE_DIR/seen\"\necho posted > \"\$REVIEW_URL_FILE\"\n");
        $round = $this->dir.'/state/issue-5/round-1';

        $this->snippet('run_reviewer 5 7 1 main UIUX app http://x');
        $this->snippet('run_reviewer 5 7 1 main UIUX none "no app"');
        $this->snippet('run_reviewer 5 7 1 main Standards');

        $this->assertSame(
            "[## Round 1: UI/UX] $round/screenshots\n[## Round 1: UI/UX] \n[## Round 1: Standards] \n",
            (string) file_get_contents($this->dir.'/seen'),
        );
    }

    public function test_the_reviewer_is_told_the_runner_attaches_the_screenshots(): void
    {
        $this->fakePhp("echo '[]'\n");
        $this->snippet('run_reviewer 5 7 1 main UIUX app http://x');

        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/round-1/uiux.prompt.md');
        $this->assertStringContainsString('attaches them to your comment', $prompt);
    }

    public function test_a_reviewer_cannot_post_a_second_comment(): void
    {
        $this->post($this->body());
        $p = $this->post($this->body());

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('already posted', $p->getErrorOutput());
        $this->assertSame(1, substr_count($this->calls(), 'pr comment'));
    }

    public function test_the_heading_must_name_the_round_and_the_reviewer(): void
    {
        $p = $this->post($this->body('## Round 2: Standards'));

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('first line must be exactly: ## Round 1: Standards', $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_the_four_sections_are_required(): void
    {
        $p = $this->post("## Round 1: Standards\n\n### Passed\nx\n\nVerdict: pass\n");

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('section headed "### Failed"', $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_the_last_line_must_be_a_verdict(): void
    {
        $p = $this->post($this->body(verdict: 'Looks good to me'));

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('last line must be', $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_extra_sections_the_runner_asks_for_are_required(): void
    {
        $env = $this->env() + ['REVIEW_EXTRA_SECTIONS' => "Understanding\nPages left out"];

        $p = $this->post($this->body(), $env);
        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('section headed "### Understanding"', $p->getErrorOutput());
        $this->assertSame('', $this->calls());

        $full = str_replace("### Right\n", "### Understanding\nx\n\n### Pages left out\nNone.\n\n### Right\n", $this->body());
        $p = $this->post($full, $env);
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
    }

    public function test_a_human_decision_verdict_needs_its_question(): void
    {
        $this->assertNotSame(0, $this->post($this->body(verdict: 'Verdict: human decision'))->getExitCode());
        $p = $this->post($this->body(verdict: 'Verdict: human decision Should the login exist in staging?'));

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
    }

    public function test_an_unverified_verdict_needs_what_a_person_must_check(): void
    {
        $env = ['REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env();
        $heading = '## Round 1: UI/UX';

        $this->assertNotSame(0, $this->post($this->body($heading, 'Verdict: unverified'), $env)->getExitCode());
        $p = $this->post($this->body($heading, "### What I tried\nUI: opened the dialog. Database: none needed.\n\nVerdict: unverified Does the offer dialog fit at phone width?"), $env);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('pr comment', $this->calls());
    }

    public function test_the_uiux_comment_needs_a_records_created_section_and_accepts_nothing(): void
    {
        $env = ['REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env();
        $without = str_replace("### Records created\nNothing.\n\n", '', $this->body('## Round 1: UI/UX'));

        $p = $this->post($without, $env);
        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('Records created', $p->getErrorOutput());

        $empty = str_replace("### Records created\nNothing.\n", "### Records created\n", $this->body('## Round 1: UI/UX'));
        $this->assertNotSame(0, $this->post($empty, $env)->getExitCode());

        $this->assertSame(0, $this->post($this->body('## Round 1: UI/UX'), $env)->getExitCode());
    }

    public function test_the_uiux_comment_accepts_a_records_created_section_with_entries(): void
    {
        $env = ['REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env();
        $body = str_replace("### Records created\nNothing.", "### Records created\n- Client Ana, UI: created on /clients.\n- Offer, database: `scripts/review-artisan.sh review:create Offer name=X` (the UI could not have produced this)", $this->body('## Round 1: UI/UX'));

        $this->assertSame(0, $this->post($body, $env)->getExitCode());
    }

    public function test_a_uiux_unverified_verdict_needs_a_what_i_tried_section(): void
    {
        $env = ['REVIEW_HEADING' => '## Round 1: UI/UX'] + $this->env();
        $p = $this->post($this->body('## Round 1: UI/UX', 'Verdict: unverified Check the dialog.'), $env);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('What I tried', $p->getErrorOutput());
        $this->assertFileDoesNotExist($this->dir.'/calls');
    }

    public function test_the_other_reviewers_need_neither_new_section(): void
    {
        $this->assertSame(0, $this->post($this->body('## Round 1: Standards'))->getExitCode());
    }

    public function test_the_uiux_prompt_explains_records_created_what_i_tried_and_missing_data(): void
    {
        $this->fakePhp("echo '[]'\n");
        $this->snippet('run_reviewer 5 7 1 main UIUX app "ran"');
        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/round-1/uiux.prompt.md');

        $this->assertStringContainsString('### Records created', $prompt);
        $this->assertStringContainsString('the UI could not have produced this', $prompt);
        $this->assertStringContainsString('### What I tried', $prompt);
        $this->assertStringContainsString('Missing data is never a reason', $prompt);
    }

    public function test_only_the_uiux_reviewer_may_post_an_unverified_verdict(): void
    {
        foreach (['Standards', 'Spec', 'Security'] as $name) {
            $env = ['REVIEW_HEADING' => "## Round 1: $name"] + $this->env();
            $p = $this->post($this->body("## Round 1: $name", 'Verdict: unverified Could not read the migration.'), $env);

            $this->assertNotSame(0, $p->getExitCode(), $name);
            $this->assertStringContainsString('only the UI/UX reviewer may give the verdict unverified', $p->getErrorOutput());
        }

        $this->assertFileDoesNotExist($this->dir.'/calls');
    }

    public function test_the_post_call_cannot_edit_or_delete(): void
    {
        $this->post($this->body());

        $this->assertStringNotContainsString('PATCH', $this->calls());
        $this->assertStringNotContainsString('--edit', $this->calls());
        $this->assertStringNotContainsString('delete', $this->calls());
    }

    public function test_read_verdict_returns_the_last_line_without_its_prefix(): void
    {
        file_put_contents($this->dir.'/b.md', $this->body(verdict: 'Verdict: human decision Ship it?')."\n\n");
        $p = $this->snippet('read_verdict '.$this->dir.'/b.md');

        $this->assertSame("human decision Ship it?\n", $p->getOutput());
    }

    public function test_three_reviewers_each_post_one_comment_and_the_runner_collects_their_verdicts(): void
    {
        file_put_contents($this->dir.'/bodies/standards.md', $this->body('## Round 1: Standards'));
        file_put_contents($this->dir.'/bodies/spec.md', $this->body('## Round 1: Spec', 'Verdict: changes'));
        // Security never posts a valid comment.
        $p = $this->snippet('start_reviewers 5 7 1 main; wait_for_reviewers; collect_reviewers 5 1; cat "$(round_dir 5 1)/reviewers.tsv"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $rows = explode("\n", trim($p->getOutput()));
        $this->assertCount(3, $rows);
        $this->assertMatchesRegularExpression('#^Standards\tpass\thttps://github.com/o/r/pull/7\#issuecomment-#', $rows[0]);
        $this->assertMatchesRegularExpression('#^Spec\tchanges\thttps://#', $rows[1]);
        $this->assertStringStartsWith("Security\tno comment\t", $rows[2]);
        $this->assertSame(2, substr_count($this->calls(), 'pr comment'));
    }

    public function test_the_index_links_each_reviewer_and_marks_a_missing_comment(): void
    {
        file_put_contents($this->dir.'/bodies/standards.md', $this->body('## Round 1: Standards'));
        $p = $this->snippet('post_start_comment 5 7 1 review pending ""; start_reviewers 5 7 1 main; wait_for_reviewers; collect_reviewers 5 1; finish_round 5 1 pass "$(round_dir 5 1)/reviewers.tsv"');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $index = (string) file_get_contents($this->dir.'/state/issue-5/round-1/index.md');
        $this->assertMatchesRegularExpression('#- Standards: pass \(\[comment\]\(https://#', $index);
        $this->assertStringContainsString('- Security: no comment (see ', $index);
        $this->assertStringNotContainsString('[comment](', explode('- Security', $index)[1]);
    }

    private function fakePhp(string $body): void
    {
        file_put_contents($this->dir.'/php', "#!/bin/sh\necho \"\$@\" > \"\$FAKE_DIR/php-args\"\n".$body);
        chmod($this->dir.'/php', 0755);
    }

    public function test_the_route_table_is_written_to_the_state_folder_before_the_uiux_reviewer_starts(): void
    {
        $this->fakePhp("echo '[{\"uri\":\"clients\",\"name\":\"clients.index\"}]'\n");
        $routes = $this->dir.'/state/issue-5/round-1/routes.json';
        $seen = $this->dir.'/seen-by-planner.json';
        file_put_contents($this->dir.'/claude', "#!/bin/sh\ncp '$routes' '$seen'\n");
        $p = $this->snippet('run_uiux_plan 5 7 1 main');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('route:list --json', (string) file_get_contents($this->dir.'/php-args'));
        $this->assertFileExists($routes);
        $this->assertStringContainsString('clients.index', (string) file_get_contents($seen));
    }

    public function test_the_planning_session_does_not_start_when_the_route_table_cannot_be_written(): void
    {
        $this->fakePhp("echo boom >&2\nexit 1\n");
        file_put_contents($this->dir.'/claude', "#!/bin/sh\ntouch \"\$FAKE_DIR/claude-ran\"\n");
        $p = $this->snippet('run_uiux_plan 5 7 1 main');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertFileDoesNotExist($this->dir.'/claude-ran');
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-1/routes.json');
        $this->assertStringContainsString('could not write the route table', (string) file_get_contents($this->dir.'/state/issue-5/round-1/uiux-plan.log'));
    }

    public function test_the_planning_session_sets_no_review_variables_so_the_post_call_refuses(): void
    {
        // The harness passes the review variables to every snippet, so check the function itself.
        $script = (string) file_get_contents(__DIR__.'/../../../scripts/implement-stack.sh');
        preg_match('/^run_uiux_plan\(\) \{[^\n]*\n(.*?)^\}$/ms', $script, $m);

        $this->assertNotEmpty($m[1] ?? '');
        $this->assertStringNotContainsString('REVIEW_', $m[1]);
    }

    public function test_the_uiux_planning_prompt_tells_the_reviewer_how_to_plan_its_pages(): void
    {
        $this->fakePhp("echo '[]'\n");
        $this->snippet('run_uiux_plan 5 7 1 main');
        $round = $this->dir.'/state/issue-5/round-1';
        $prompt = (string) file_get_contents($round.'/uiux-plan.prompt.md');

        $this->assertStringContainsString("$round/routes.json", $prompt);
        $this->assertStringContainsString("$round/plan.json", $prompt);
        $this->assertStringContainsString('page of the same name', $prompt);
        $this->assertStringContainsString('pages its changed actions render', $prompt);
        $this->assertStringContainsString('at most five pages', $prompt);
        $this->assertStringContainsString('unresolved', $prompt);
        $this->assertStringContainsString('does not create', $prompt);
        $this->assertStringContainsString('database/seeders/DemoSeeder.php', $prompt);
        $this->assertStringContainsString('Write nothing into the repository', $prompt);
        $this->assertStringContainsString('Do not post a comment', $prompt);
        $this->assertStringNotContainsString('php artisan dusk', $prompt);
    }

    public function test_the_uiux_review_prompt_names_the_browser_check_states_and_the_unverified_verdict(): void
    {
        $this->fakePhp("echo '[]'\n");
        $this->snippet('run_reviewer 5 7 1 main UIUX app "ran: empty and demo states"');
        $round = $this->dir.'/state/issue-5/round-1';
        $prompt = (string) file_get_contents($round.'/uiux.prompt.md');

        $this->assertStringContainsString('Browser check: ran: empty and demo states', $prompt);
        $this->assertStringContainsString("$round/screenshots", $prompt);
        $this->assertStringContainsString('empty-obligations-desktop.png', $prompt);
        $this->assertStringContainsString('Verdict: unverified <what a person must check>', $prompt);
        $this->assertStringNotContainsString('php artisan dusk', $prompt);
    }

    public function test_the_standards_prompt_does_not_block_on_a_glossary_term_the_criteria_do_not_ask_for(): void
    {
        $this->snippet('run_reviewer 5 7 1 main Standards');
        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/round-1/standards.prompt.md');

        $this->assertStringContainsString('not a reason for changes', $prompt);
        $this->assertStringContainsString('unless the issue\'s acceptance criteria ask for the glossary entry', $prompt);
        $this->assertStringContainsString('### Glossary section', $prompt);
        $this->assertStringContainsString('sends this list to the parent spec', $prompt);
    }

    public function test_the_standards_prompt_does_not_block_on_a_glossary_entry_the_change_made_stale(): void
    {
        $this->snippet('run_reviewer 5 7 1 main Standards');
        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/round-1/standards.prompt.md');

        // Ticket #250 failed on this: the Obligation entry no longer described the change,
        // and the implementer may not edit GLOSSARY.md.
        $this->assertStringContainsString('an existing entry the change makes incomplete or wrong, both go under ### Glossary and the verdict stays pass', $prompt);
        $this->assertStringContainsString('"- Update <entry>: <what it must say now>"', $prompt);
    }

    public function test_only_the_uiux_prompt_offers_the_unverified_verdict(): void
    {
        foreach (['Standards' => 'standards', 'Spec' => 'spec', 'Security' => 'security'] as $name => $key) {
            $this->snippet("run_reviewer 5 7 1 main $name");
            $prompt = (string) file_get_contents($this->dir."/state/issue-5/round-1/$key.prompt.md");

            $this->assertStringContainsString('Verdict: pass | Verdict: changes | Verdict: human decision', $prompt, $name);
            $this->assertStringNotContainsString('unverified', $prompt, $name);
        }
    }

    public function test_the_planning_prompt_asks_for_pages_without_steps_or_states(): void
    {
        $this->fakePhp("echo '[]'\n");
        $this->snippet('run_uiux_plan 5 7 1 main');
        $prompt = (string) file_get_contents($this->dir.'/state/issue-5/round-1/uiux-plan.prompt.md');

        $this->assertStringContainsString('List pages only', $prompt);
        $this->assertStringContainsString('has no "steps" and no "states"', $prompt);
        $this->assertStringNotContainsString('{"press"', $prompt);
    }

    public function test_the_other_reviewers_get_no_route_table_or_planning_instructions(): void
    {
        $this->snippet('run_reviewer 5 7 1 main Standards');
        $round = $this->dir.'/state/issue-5/round-1';

        $this->assertFileDoesNotExist($round.'/routes.json');
        $this->assertStringNotContainsString('plan.json', (string) file_get_contents($round.'/standards.prompt.md'));
    }

    public function test_the_reviewer_allow_lists_hold_only_the_post_call_for_every_reviewer(): void
    {
        foreach (['standards', 'spec', 'security'] as $key) {
            $p = $this->snippet("reviewer_allow $key");
            $this->assertSame(
                "Bash(scripts/post-review-comment.sh:*)\nBash({$this->dir}/scripts/post-review-comment.sh:*)\n",
                $p->getOutput(),
            );
        }
    }

    public function test_every_reviewer_prompt_says_never_to_change_directory_and_names_both_post_paths(): void
    {
        foreach (['Standards' => 'standards', 'Spec' => 'spec', 'Security' => 'security'] as $name => $key) {
            $this->snippet("run_reviewer 5 7 1 main $name");
            $prompt = (string) file_get_contents($this->dir."/state/issue-5/round-1/$key.prompt.md");
            $this->assertStringContainsString('Never change directory', $prompt, $key);
            $this->assertStringContainsString('scripts/post-review-comment.sh ', $prompt, $key);
            $this->assertStringContainsString("{$this->dir}/scripts/post-review-comment.sh ", $prompt, $key);
        }
        $this->fakePhp("echo '[]'\n");
        $this->snippet('run_reviewer 5 7 1 main UIUX none x; run_uiux_plan 5 7 1 main');
        $round = $this->dir.'/state/issue-5/round-1';
        $this->assertStringContainsString('Never change directory', (string) file_get_contents($round.'/uiux.prompt.md'));
        $this->assertStringContainsString('Never change directory', (string) file_get_contents($round.'/uiux-plan.prompt.md'));
    }

    public function test_the_allow_entry_for_the_absolute_path_names_the_post_script_only(): void
    {
        foreach (['standards', 'spec', 'security', 'uiux'] as $key) {
            foreach (explode("\n", trim($this->snippet("reviewer_allow $key")->getOutput())) as $entry) {
                if ($key === 'uiux' && (str_starts_with($entry, 'mcp__playwright__browser_') || str_contains($entry, 'scripts/review-artisan.sh:'))) {
                    $this->assertMatchesRegularExpression('#^(mcp__playwright__browser_[a-z_]+|Bash\((/[^ ()*]*/)?scripts/review-artisan\.sh:\*\))$#', $entry);

                    continue;
                }
                $this->assertMatchesRegularExpression('#^Bash\((/[^ ()*]*/)?scripts/post-review-comment\.sh:\*\)$#', $entry);
            }
        }
    }
}
