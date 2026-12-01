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
    body="${REVIEW_URL_FILE%-url}.md"
    printf '%s\n\n### Passed\nA.\n\n### Failed\nNothing.\n\n### Wrong\nNothing.\n\n### Right\nB.\n\n### Understanding\nU.\n\n### Pages left out\nNothing.\n\nVerdict: pass\n' "$REVIEW_HEADING" > "$body"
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

    public function test_a_normal_round_does_not_set_the_dry_run_folder(): void
    {
        $this->commitFile('resources/js/pages/obligations.tsx');

        $p = $this->dryRun('UIUX_DRY_RUN=""; uiux_review 5 7 1 main pass ""');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertFileDoesNotExist($this->dir.'/state/issue-5/round-1/dry-run');
        $this->assertStringContainsString('pr comment 7', $this->file('calls'));
    }
}
