<?php

declare(strict_types=1);

/**
 * Pre-commit quality regeneration.
 *
 * When the staged files include graded code (application code, frontend source,
 * tests or database), runs scripts/generate-quality.php and stages docs/quality.md
 * so the regenerated doc lands in the same commit. A commit that touches none of
 * it (a docs-only commit, say) skips regeneration. The elapsed time is printed.
 * Exits 1 when the generator fails, which blocks the commit.
 *
 * Runs from the lint-staged `*` entry in package.json (lint-staged appends the
 * staged file names, which are ignored).
 *
 * Usage: php scripts/quality-precommit.php [root] [--files=a,b] [--results=<file.json>]
 *   --files=a,b       an explicit list of changed files instead of the staged ones (tests)
 *   --results=<file>  passed on to the generator (tests)
 */
$started = microtime(true);
$root = dirname(__DIR__);
$files = null;
$extra = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--files=')) {
        $files = array_filter(explode(',', substr($arg, 8)));
    } elseif (str_starts_with($arg, '--results=')) {
        $extra[] = $arg;
    } elseif (! str_starts_with($arg, '--') && is_dir($arg)) {
        $root = rtrim($arg, '/');
    }
}

/** @return array{0:int,1:list<string>} */
function git(string $root, string $args): array
{
    exec('git -C '.escapeshellarg($root).' '.$args.' 2>&1', $output, $code);

    return [$code, $output];
}

if ($files === null) {
    [$code, $files] = git($root, 'diff --cached --name-only --diff-filter=ACMRD');
    if ($code !== 0) {
        fwrite(STDERR, "quality regeneration: git failed:\n".implode("\n", $files)."\n");
        exit(1);
    }
}

$graded = array_filter($files, fn (string $file): bool => preg_match('#^(app|resources/js|tests|database)/#', $file) === 1);
if ($graded === []) {
    echo "Quality regeneration skipped: no graded code staged.\n";
    exit(0);
}

$command = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/generate-quality.php').' '.escapeshellarg($root);
foreach ($extra as $arg) {
    $command .= ' '.escapeshellarg($arg);
}
passthru($command, $code);
if ($code !== 0) {
    fwrite(STDERR, "quality regeneration: the generator failed, so the commit is blocked.\n");
    exit(1);
}

[$code, $output] = git($root, 'add -- docs/quality.md');
if ($code !== 0) {
    fwrite(STDERR, "quality regeneration: git add failed:\n".implode("\n", $output)."\n");
    exit(1);
}
printf("Quality regeneration took %.1fs.\n", microtime(true) - $started);
