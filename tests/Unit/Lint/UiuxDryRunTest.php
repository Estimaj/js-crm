<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs uiux_dry_run of scripts/implement-stack.sh against a fake worktree with a ticket
 * branch, a fake stack, a fake GitHub CLI, a fake php and a fake claude. The fake claude
 * is the planning session when its prompt says so, and a reviewer that posts through the
 * real scripts/post-review-comment.sh otherwise.
 */
final class UiuxDryRunTest extends TestCase
{
    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        $this->root = (string) realpath(__DIR__.'/../../..');
        $this->dir = sys_get_temp_dir().'/uiux-dry-run-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/state', 0777, true);
        mkdir($this->dir.'/repo/scripts', 0777, true);
        mkdir($this->dir.'/repo/node_modules/@playwright/mcp', 0777, true);
        touch($this->dir.'/repo/node_modules/@playwright/mcp/cli.js');
        file_put_contents($this->dir.'/repo/.env', "APP_URL=http://localhost:8123\n");
        copy($this->root.'/scripts/post-review-comment.sh', $this->dir.'/repo/scripts/post-review-comment.sh');
        chmod($this->dir.'/repo/scripts/post-review-comment.sh', 0755);
        // The fake GitHub CLI logs every call and answers only reads.
        $this->script('gh', <<<'SH'
echo "$@" >> "$FAKE_DIR/calls"
case "$1 $2" in
  "issue view") echo "Obligations get a dialog" ;;
  "pr list") [ -z "$FAKE_PR" ] || printf '%s\t%s\n' "$FAKE_PR" main ;;
  "pr comment") [ "$3" != 0 ] || exit 1; echo https://github.com/o/r/pull/7#issuecomment-1 ;;
  *) echo "unexpected gh call: $*" >> "$FAKE_DIR/writes" ;;
esac
SH);
        // The fake bootstrap records the branch it ran on.
        $this->script('repo/scripts/bootstrap.sh', 'git branch --show-current >> "$FAKE_DIR/bootstraps"'."\n");
        $this->script('repo/scripts/stack-up.sh', <<<'SH'
echo "up $1" >> "$FAKE_DIR/events"
[ "$1" = preflight ] || [ "$1" = verify-login ] || [ "$1" = demo-data ] || touch "$FAKE_DIR/stack-is-up"
SH);
        $this->script('repo/scripts/stack-down.sh', "echo \"down \$1\" >> \"\$FAKE_DIR/events\"\nrm -f \"\$FAKE_DIR/stack-is-up\"\n");
        $this->script('claude', <<<'SH'
case "$2" in
  *"You are planning the UI/UX check"*)
    plan=$(printf '%s\n' "$2" | sed -n 's/.*Write the plan as JSON to \([^ ]*\) and nowhere else.*/\1/p')
    echo '{"pages":[{"page":"obligations","path":"/obligations","reason":"changed"}]}' > "$plan"
    ;;
  *)
    echo review >> "$FAKE_DIR/events"
    printf '%s\n' "$@" > "$FAKE_DIR/review-args"
    env | grep '^REVIEW_' | sort > "$FAKE_DIR/review-env"
    model=""; effort=""; prev=""
    for a in "$@"; do [ "$prev" != --model ] || model=$a; [ "$prev" != --effort ] || effort=$a; prev=$a; done
    # FAKE_FIRST says what the round's first session does and FAKE_RETRY what a later one does:
    # post (default), unverified, none (ends without posting), crash (exits 1) or hang.
    if [ -s "$FAKE_DIR/sessions" ]; then mode=${FAKE_RETRY:-post}; else mode=${FAKE_FIRST:-post}; fi
    echo "$model" >> "$FAKE_DIR/sessions"
    echo "$effort" >> "$FAKE_DIR/efforts"
    case "$mode" in
      crash) exit 1 ;;
      none) exit 0 ;;
      hang) sleep 30; exit 0 ;;
    esac
    body="${REVIEW_URL_FILE%-url}.md"
    verdict="Verdict: pass"; tried=""
    if [ "$mode" = unverified ]; then
      verdict="Verdict: unverified no live check"; tried='### What I tried\nUI: nothing opened.\n\n'
    fi
    printf '%s\n\n### Passed\nA.\n\n### Failed\nNothing.\n\n### Wrong\nNothing.\n\n### Right\nB.\n\n### Understanding\nU.\n\n### Pages left out\nNothing.\n\n### Records created\nNothing.\n\n'"$tried$verdict"'\n' "$REVIEW_HEADING" > "$body"
    "${FAKE_POST:-$FAKE_ROOT/scripts/post-review-comment.sh}" "$body" >/dev/null
    ;;
esac
SH);
        $this->script('php', <<<'SH'
case "$*" in
  *route:list*) echo '[]' ;;
  *dusk*)
    mkdir -p "$DUSK_ARTIFACTS_DIR/screenshots"
    touch "$DUSK_ARTIFACTS_DIR/screenshots/$DUSK_SCREENSHOT_STATE-obligations-desktop.png"
    touch "$DUSK_ARTIFACTS_DIR/screenshots/$DUSK_SCREENSHOT_STATE-obligations-phone.png"
    ;;
esac
SH);
        $this->git('init', '-q', '-b', 'main');
        $this->git('config', 'user.email', 't@t');
        $this->git('config', 'user.name', 't');
        file_put_contents($this->dir.'/repo/README.md', 'x');
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'x');
        $this->git('update-ref', 'refs/remotes/origin/main', 'HEAD');
        $this->git('checkout', '-q', '-b', 'feat/issue-5-obligations-get-a-dialog');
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

    private function commitFile(string $path): void
    {
        mkdir(dirname($this->dir.'/repo/'.$path), 0777, true);
        file_put_contents($this->dir.'/repo/'.$path, 'x');
        $this->git('add', $path);
        $this->git('commit', '-q', '-m', 'change');
    }

    /** @param array<string, string> $env */
    private function dryRun(string $snippet = 'uiux_dry_run 5', array $env = []): Process
    {
        $p = new Process(['bash', '-c', "source {$this->root}/scripts/implement-stack.sh; STATE_DIR={$this->dir}/state; STATE_FILE=\$STATE_DIR/state.tsv; WORKTREE={$this->dir}/repo; REPO=o/r; BASE_BRANCH=main; UIUX_DRY_RUN=5; "
            ."load_reviewers {$this->root}; $snippet"], null, $env + [
                'PATH' => $this->dir.':'.getenv('PATH'),
                'FAKE_DIR' => $this->dir,
                'FAKE_ROOT' => $this->root,
                'FAKE_PR' => '7',
            ] + $this->gitEnv());
        $p->run();

        return $p;
    }

    private function roundDir(): string
    {
        $dirs = glob($this->dir.'/state/issue-5/round-dry-*') ?: [];
        $this->assertCount(1, $dirs);

        return $dirs[0];
    }

    private function file(string $name): string
    {
        return (string) @file_get_contents($this->dir.'/'.$name);
    }

    public function test_the_comment_and_every_image_end_up_in_the_rounds_folder_and_gh_sees_no_write(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $p = $this->dryRun();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
        $dry = $this->roundDir().'/dry-run';
        $comment = (string) file_get_contents($dry.'/comment.md');
        $this->assertStringStartsWith('## Round dry-', $comment);
        $this->assertStringEndsWith("Verdict: pass\n", $comment);
        foreach (['empty', 'demo'] as $state) {
            foreach (['desktop', 'phone'] as $width) {
                $this->assertFileExists("$dry/attachments/$state-obligations-$width.png");
            }
        }
        $this->assertFileDoesNotExist($this->dir.'/writes');
        $this->assertStringNotContainsString('comment', $this->file('calls'));
        $this->assertStringNotContainsString('edit', $this->file('calls'));
        $this->assertStringNotContainsString('create', $this->file('calls'));
        $this->assertSame(['down stop', 'up ', 'up verify-login', 'up demo-data', 'review', 'down stop'], array_values(array_filter(explode("\n", $this->file('events')), fn ($e) => $e !== '' && ! str_starts_with($e, 'up preflight'))));
        $this->assertFileDoesNotExist($this->dir.'/stack-is-up');
    }

    public function test_it_marks_nothing_stacked_or_failed_and_leaves_the_branch_as_it_was(): void
    {
        $this->commitFile('routes/web.php');
        $head = trim((new Process(['git', '-C', $this->dir.'/repo', 'rev-parse', 'HEAD'], null, $this->gitEnv()))->mustRun()->getOutput());

        $this->dryRun();

        $this->assertFileDoesNotExist($this->dir.'/state/state.tsv');
        $this->assertFileDoesNotExist($this->roundDir().'/start-comment-id');
        $this->assertSame($head, trim((new Process(['git', '-C', $this->dir.'/repo', 'rev-parse', 'HEAD'], null, $this->gitEnv()))->mustRun()->getOutput()));
    }

    public function test_a_ticket_without_a_pull_request_is_replayed_against_the_base_branch(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $p = $this->dryRun('uiux_dry_run 5', ['FAKE_PR' => '']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
        $this->assertFileExists($this->roundDir().'/dry-run/comment.md');
        $this->assertStringContainsString('pull request ):', $p->getOutput());
    }

    public function test_the_dependencies_installed_are_those_of_the_tickets_branch_not_the_one_the_worktree_was_on(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');
        $this->git('checkout', '-q', 'main');

        $p = $this->dryRun();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
        $this->assertSame("feat/issue-5-obligations-get-a-dialog\n", $this->file('bootstraps'));
    }

    public function test_a_ticket_without_ui_files_runs_no_round(): void
    {
        $this->commitFile('app/Models/Thing.php');

        $p = $this->dryRun();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('has no UI/UX round', $p->getOutput());
        $this->assertSame('', $this->file('events'));
    }

    public function test_a_missing_branch_stops_with_a_message(): void
    {
        $this->git('checkout', '-q', 'main');
        $this->git('branch', '-q', '-D', 'feat/issue-5-obligations-get-a-dialog');

        $p = $this->dryRun();

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('does not exist', $p->getErrorOutput());
    }

    public function test_the_option_needs_an_issue_number(): void
    {
        $p = $this->dryRun('parse_args --uiux-dry-run');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('needs one issue number', $p->getErrorOutput());
    }

    public function test_a_branch_whose_post_script_ignores_the_dry_run_cannot_post_to_the_real_pull_request(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');
        // A post script cut before the dry-run mode: it always runs gh pr comment.
        $this->script('old-post.sh', "gh pr comment \"\$REVIEW_PR\" --repo \"\$REVIEW_REPO\" --body-file \"\$1\"\n");

        $p = $this->dryRun('uiux_dry_run 5', ['FAKE_POST' => $this->dir.'/old-post.sh']);

        $calls = $this->file('calls');
        $this->assertStringNotContainsString('pr comment 7', $calls);
        $this->assertMatchesRegularExpression('/^pr comment 0 --repo dry-run /m', $calls);
        $this->assertDoesNotMatchRegularExpression('/^pr comment .*--repo o\/r/m', $calls);
        $this->assertFileDoesNotExist($this->dir.'/writes');
        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
    }

    /** @return list<string> the value after every occurrence of the flag in the reviewer's arguments */
    private function flagValues(string $flag): array
    {
        $args = explode("\n", $this->file('review-args'));
        $values = [];
        foreach ($args as $i => $arg) {
            if ($arg === $flag) {
                $values[] = $args[$i + 1];
            }
        }

        return $values;
    }

    public function test_the_reviewer_runs_on_the_light_tier_with_a_strict_mcp_config_holding_only_the_browser_server(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $p = $this->dryRun();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
        $this->assertSame(['claude-haiku-5-5'], $this->flagValues('--model'));
        $this->assertSame(['xhigh'], $this->flagValues('--effort'));
        $this->assertContains('--strict-mcp-config', explode("\n", $this->file('review-args')));
        $config = $this->roundDir().'/uiux-mcp.json';
        $this->assertSame([$config], $this->flagValues('--mcp-config'));
        $servers = json_decode((string) file_get_contents($config), true, flags: JSON_THROW_ON_ERROR)['mcpServers'];
        $this->assertSame(['playwright'], array_keys($servers));
        $args = $servers['playwright']['args'];
        $this->assertStringEndsWith('/node_modules/@playwright/mcp/cli.js', $args[0]);
        $this->assertContains('--headless', $args);
        $this->assertContains('--isolated', $args);
        $this->assertNotContains('--browser', $args);
        $this->assertNotContains('--executable-path', $args);
        $this->assertSame('http://localhost:8123', $args[array_search('--allowed-origins', $args, true) + 1]);
        $this->assertSame($this->roundDir().'/screenshots', $args[array_search('--output-dir', $args, true) + 1]);
    }

    public function test_the_reviewer_is_allowed_the_listed_browser_tools_the_wrapper_the_post_script_and_writes_in_the_round_only(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $this->dryRun();

        $allowed = array_values(array_filter(array_slice(explode("\n", $this->file('review-args')), array_search('--allowedTools', explode("\n", $this->file('review-args')), true) + 1)));
        $tools = array_values(array_filter($allowed, fn (string $t) => str_starts_with($t, 'mcp__')));
        $this->assertEqualsCanonicalizing(array_map(fn (string $t) => 'mcp__playwright__browser_'.$t, [
            'navigate', 'navigate_back', 'snapshot', 'click', 'type', 'fill_form', 'select_option', 'press_key', 'hover', 'resize',
            'take_screenshot', 'wait_for', 'console_messages', 'network_requests', 'tabs', 'handle_dialog', 'find', 'close',
        ]), $tools);
        $worktree = $this->dir.'/repo';
        foreach (['post-review-comment.sh', 'review-artisan.sh'] as $script) {
            $this->assertContains("Bash(scripts/$script:*)", $allowed);
            $this->assertContains("Bash($worktree/scripts/$script:*)", $allowed);
        }
        $round = $this->roundDir();
        $this->assertContains("Write(/$round/uiux-comment.md)", $allowed);
        $this->assertContains("Write(/$round/screenshots/**)", $allowed);
        $this->assertNotContains("Write(/$round/**)", $allowed);
        $this->assertSame(['default'], $this->flagValues('--permission-mode'));
        foreach (['browser_evaluate', 'browser_run_code', 'browser_file_upload', 'browser_drop'] as $banned) {
            $this->assertStringNotContainsString($banned, $this->file('review-args'));
        }
    }

    public function test_the_reviewer_gets_the_wrappers_stack_and_log_folder_and_the_prompt_covers_the_browser_rules(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $this->dryRun();

        $env = $this->file('review-env');
        $this->assertStringContainsString("REVIEW_STACK=js-crm-repo\n", $env);
        $this->assertStringContainsString('REVIEW_LOG_DIR='.$this->roundDir()."\n", $env);
        $prompt = (string) file_get_contents($this->roundDir().'/uiux.prompt.md');
        foreach (['test@example.com', 'UI first', 'setup only', '-desktop.png', '-phone.png', 'Never change directory'] as $needle) {
            $this->assertStringContainsStringIgnoringCase($needle, $prompt);
        }
    }

    public function test_a_round_without_the_app_gets_no_browser_no_wrapper_and_an_empty_strict_config(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $this->dryRun('UIUX_DRY_RUN=""; run_reviewer 5 7 1 main UIUX none "no app" || true');

        $args = $this->file('review-args');
        $this->assertStringNotContainsString('mcp__playwright', $args);
        $this->assertStringNotContainsString('review-artisan.sh', $args);
        $this->assertStringContainsString('--strict-mcp-config', $args);
        $this->assertSame('{"mcpServers":{}}', trim((string) file_get_contents($this->dir.'/state/issue-5/round-1/uiux-mcp.json')));
        $this->assertStringNotContainsString('REVIEW_STACK=js-crm', $this->file('review-env'));
    }

    public function test_the_other_reviewers_get_no_browser_and_their_tiers_model_and_effort(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $this->dryRun('run_reviewer 5 7 1 main Spec || true');

        $args = $this->file('review-args');
        $this->assertStringNotContainsString('mcp__playwright', $args);
        $this->assertStringNotContainsString('--strict-mcp-config', $args);
        $this->assertSame(['claude-haiku-5-5'], $this->flagValues('--model'));
        $this->assertSame(['xhigh'], $this->flagValues('--effort'));
    }

    public function test_a_normal_round_does_not_set_the_dry_run_folder(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $p = $this->dryRun('UIUX_DRY_RUN=""; uiux_review 5 7 1 main ""');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-1/dry-run');
        $this->assertStringContainsString('pr comment 7', $this->file('calls'));
    }

    /** @param array<string, string> $env */
    private function round(array $env = [], string $config = ''): Process
    {
        $this->commitFile('resources/js/pages/obligations.tsx');
        $load = $config === '' ? '' : "load_reviewers $config; ";

        return $this->dryRun('UIUX_DRY_RUN=""; '.$load.'uiux_review 5 7 1 main ""; collect_reviewers 5 1 1; tail -n 1 "$(round_dir 5 1)/reviewers.tsv"', $env);
    }

    /** @return list<string> */
    private function sessions(): array
    {
        return array_values(array_filter(explode("\n", $this->file('sessions'))));
    }

    /** @return list<string> the effort each session started with, '' when it had none */
    private function efforts(): array
    {
        return explode("\n", rtrim($this->file('efforts'), "\n"));
    }

    /** The round's reviewers.json folder with the standard tier on Sonnet at medium, so a retry differs from the first run. */
    private function standardOnSonnet(): string
    {
        return $this->configFolder(function (array &$config): void {
            $config['models']['standard'] = ['model' => 'claude-sonnet-5-5', 'effort' => 'medium'];
        });
    }

    /** A folder whose scripts/reviewers.json is the real one after $edit has changed it. */
    private function configFolder(callable $edit): string
    {
        $config = json_decode((string) file_get_contents($this->root.'/scripts/reviewers.json'), true, flags: JSON_THROW_ON_ERROR);
        $edit($config);
        $folder = $this->dir.'/cfg-'.bin2hex(random_bytes(3));
        mkdir($folder.'/scripts', 0777, true);
        file_put_contents($folder.'/scripts/reviewers.json', json_encode($config, JSON_THROW_ON_ERROR));

        return $folder;
    }

    public function test_the_session_runs_with_the_spend_cap_from_the_configuration(): void
    {
        $this->round();

        $this->assertSame(['3'], $this->flagValues('--max-budget-usd'));
        $this->assertSame(['claude-haiku-5-5'], $this->sessions());
    }

    public function test_a_session_that_hits_a_cap_is_run_again_on_the_standard_tier_with_the_same_caps(): void
    {
        $p = $this->round(['FAKE_FIRST' => 'none'], $this->standardOnSonnet());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['claude-haiku-5-5', 'claude-sonnet-5-5'], $this->sessions());
        $this->assertSame(['xhigh', 'medium'], $this->efforts());
        $this->assertSame(['3'], $this->flagValues('--max-budget-usd'));
        $this->assertStringStartsWith("UI/UX\tpass\thttps://", $p->getOutput());
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-1/uiux-failed');
    }

    public function test_a_session_that_crashes_is_run_again_on_the_standard_tier(): void
    {
        $p = $this->round(['FAKE_FIRST' => 'crash'], $this->standardOnSonnet());

        $this->assertSame(['claude-haiku-5-5', 'claude-sonnet-5-5'], $this->sessions());
        $this->assertStringStartsWith("UI/UX\tpass\t", $p->getOutput());
    }

    public function test_a_posted_unverified_verdict_never_triggers_a_retry(): void
    {
        $p = $this->round(['FAKE_FIRST' => 'unverified']);

        $this->assertSame(['claude-haiku-5-5'], $this->sessions());
        $this->assertStringStartsWith("UI/UX\tunverified no live check\thttps://", $p->getOutput());
    }

    public function test_two_runs_without_a_comment_make_the_check_unverified_and_the_row_links_the_transcript(): void
    {
        $p = $this->round(['FAKE_FIRST' => 'crash', 'FAKE_RETRY' => 'none'], $this->standardOnSonnet());

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame(['claude-haiku-5-5', 'claude-sonnet-5-5'], $this->sessions());
        $round = $this->dir.'/state/issue-5/round-1';
        $this->assertStringStartsWith("UI/UX\tunverified ", $p->getOutput());
        $this->assertStringContainsString("(transcript: $round/uiux-retry.log)", $p->getOutput());

        // The round passes, the ticket stacks, and the pull request gets the needs-human-check label.
        $all = $round.'/all.tsv';
        $snippet = "printf 'Standards\\tpass\\thttp://x\\n' > $all; tail -n 1 $round/reviewers.tsv >> $all; decide_round pass 0 $all; flag_unverified 5 https://github.com/o/r/pull/7 $all $round";
        $p = $this->dryRun($snippet);
        $this->assertStringStartsWith("pass\n", $p->getOutput());
        $calls = $this->file('calls');
        $this->assertStringContainsString('pr edit 7', $calls);
        $this->assertStringContainsString('needs-human-check', $calls);
        $this->assertStringContainsString("(transcript: $round/uiux-retry.log)", (string) file_get_contents($round.'/needs-check-comment.md'));
    }

    public function test_a_session_over_the_time_limit_is_stopped_by_the_runner(): void
    {
        $cfg = $this->configFolder(function (array &$config): void {
            $config['reviewers']['uiux']['timeLimitMinutes'] = 0.03;
        });

        $start = time();
        $p = $this->round(['FAKE_FIRST' => 'hang', 'FAKE_RETRY' => 'hang', 'UIUX_TIME_SCALE' => '0.5'], $cfg);

        $this->assertLessThan(20, time() - $start, 'the hanging sessions were not stopped');
        $this->assertSame(['claude-haiku-5-5', 'claude-haiku-5-5'], $this->sessions());
        $this->assertStringContainsString('wall-clock limit', $this->file('state/issue-5/round-1/uiux.log'));
        $this->assertStringContainsString("UI/UX\tunverified ", $p->getOutput());
    }

    public function test_a_lost_browser_tool_falls_back_to_the_read_only_check_and_the_round_does_not_fail(): void
    {
        unlink($this->dir.'/repo/node_modules/@playwright/mcp/cli.js');
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'no browser server');
        $this->commitFile('resources/js/pages/obligations.tsx');
        $p = $this->dryRun('uiux_dry_run 5', ['FAKE_FIRST' => 'unverified']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('mcp__playwright', $this->file('review-args'));
        $this->assertSame('{"mcpServers":{}}', trim((string) file_get_contents($this->roundDir().'/uiux-mcp.json')));
        $prompt = (string) file_get_contents($this->roundDir().'/uiux.prompt.md');
        $this->assertStringContainsString('You have no browser this round', $prompt);
        $this->assertStringContainsString('the browser could not start', $prompt);
        $this->assertStringContainsString('### What I tried', $prompt);
        $this->assertSame(['claude-haiku-5-5'], $this->sessions());
        $this->assertStringContainsString('Verdict: unverified', (string) file_get_contents($this->roundDir().'/dry-run/comment.md'));
    }
}
