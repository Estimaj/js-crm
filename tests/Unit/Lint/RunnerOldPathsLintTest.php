<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Unit\Lint\Concerns\RunnerSandbox;

/**
 * Fails when a doc or a script names the runner's old sibling paths, the state folder `../<repo>-implement-stack`
 * and the build worktree `../<repo>-stack`. The runner's files now live in `.runner/` and `.claude/worktrees/runner`
 * (ADR 0009), and a doc that still names the old ones sends a reader to a folder the runner no longer reads.
 *
 * Two files may name them: ADR 0009, which records the change, and scripts/runner-paths.sh, whose legacy guard
 * looks for exactly those leftovers. This test is not scanned, because it only scans docs and scripts.
 */
final class RunnerOldPathsLintTest extends TestCase
{
    use RunnerSandbox;

    private const ALLOWED = [
        'docs/adr/0009-runner-state-lives-in-the-repo.md',
        'scripts/runner-paths.sh',
    ];

    /** The old state folder, `<name>-implement-stack`, and the old build worktree, `<name>-stack`. */
    private const OLD_PATH = '/[\w>*]-implement-stack\b|(?:\bjs-crm|<repo>|<checkout>|\*)-stack\b/';

    protected function setUp(): void
    {
        $this->sandboxUp('runner-old-paths');
    }

    protected function tearDown(): void
    {
        $this->sandboxDown();
    }

    /** @return list<string> "path:line: text" for each line that names an old path */
    private function offenders(string $root): array
    {
        $files = [];
        foreach (['README.md', 'CLAUDE.md', 'GLOSSARY.md'] as $file) {
            if (is_file($root.'/'.$file)) {
                $files[] = $file;
            }
        }
        foreach (['docs', 'scripts', '.claude/skills', '.github'] as $dir) {
            if (! is_dir($root.'/'.$dir)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && in_array($file->getExtension(), ['md', 'sh', 'php', 'json', 'yml', 'yaml', 'neon', 'txt'], true)) {
                    $files[] = ltrim(substr($file->getPathname(), strlen($root)), '/');
                }
            }
        }

        $found = [];
        foreach ($files as $file) {
            if (in_array($file, self::ALLOWED, true)) {
                continue;
            }
            foreach (file($root.'/'.$file, FILE_IGNORE_NEW_LINES) ?: [] as $n => $line) {
                if (preg_match(self::OLD_PATH, $line)) {
                    $found[] = $file.':'.($n + 1).': '.trim($line);
                }
            }
        }
        sort($found);

        return $found;
    }

    public function test_no_doc_or_script_names_the_old_sibling_paths(): void
    {
        $this->assertSame([], $this->offenders($this->repoRoot), "These files name a runner path from before ADR 0009. Use `.runner/` and `.claude/worktrees/runner`:\n");
    }

    public function test_the_pattern_catches_the_old_names_and_leaves_the_scripts_alone(): void
    {
        foreach ([
            '../js-crm-implement-stack/',
            '`../<repo>-implement-stack/`',
            'js-crm-runner-main-implement-stack',
            '(default: ../<repo>-stack)',
            'the build worktree `../js-crm-stack`',
            'for dir in "$parent"/*-implement-stack; do',
        ] as $line) {
            $this->assertSame(1, preg_match(self::OLD_PATH, $line), $line);
        }
        foreach ([
            'scripts/implement-stack.sh --dry-run',
            'bash scripts/stack-up.sh',
            'scripts/stack-down.sh stop',
            'a worktree whose name ends in `-stack`',
            'the stacked runner, `.runner/` and `.claude/worktrees/runner`',
            'full-stack developers',
        ] as $line) {
            $this->assertSame(0, preg_match(self::OLD_PATH, $line), $line);
        }
    }

    public function test_the_scan_flags_a_doc_that_names_the_old_paths_and_skips_the_two_allowed_files(): void
    {
        $root = $this->tmp.'/repo';
        mkdir($root.'/docs/adr', 0777, true);
        mkdir($root.'/scripts', 0777, true);
        file_put_contents($root.'/docs/guide.md', "Fine line.\nState is in ../js-crm-implement-stack/ here.\n");
        file_put_contents($root.'/docs/adr/0009-runner-state-lives-in-the-repo.md', "The old state was ../js-crm-implement-stack/.\n");
        file_put_contents($root.'/scripts/runner-paths.sh', "for dir in \"\$parent\"/*-implement-stack; do\n");
        file_put_contents($root.'/scripts/other.sh', "worktree=../<repo>-stack\n");

        $this->assertSame([
            'docs/guide.md:2: State is in ../js-crm-implement-stack/ here.',
            'scripts/other.sh:1: worktree=../<repo>-stack',
        ], $this->offenders($root));
    }

    public function test_the_two_allowed_files_still_need_their_allowance(): void
    {
        foreach (self::ALLOWED as $file) {
            $lines = array_filter(file($this->repoRoot.'/'.$file, FILE_IGNORE_NEW_LINES) ?: [], fn ($l) => preg_match(self::OLD_PATH, $l) === 1);
            $this->assertNotEmpty($lines, "$file no longer names an old path, so it can come off the allowlist");
        }
    }
}
