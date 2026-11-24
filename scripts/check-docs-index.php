<?php

declare(strict_types=1);

/**
 * Checks the docs index in CLAUDE.md against the docs files on disk.
 *
 * - Every Markdown file under docs/, plus GLOSSARY.md, must be linked from the
 *   "Docs index" section of CLAUDE.md.
 * - Every link in that section must point to a file that exists.
 *
 * Usage: php scripts/check-docs-index.php [root]
 * Exits 0 when the index is consistent, 1 with one message per problem.
 */

// Only a directory argument counts as the root. lint-staged appends staged file
// names to the command, and those are ignored.
$root = rtrim(isset($argv[1]) && is_dir($argv[1]) ? $argv[1] : dirname(__DIR__), '/');

$claude = $root.'/CLAUDE.md';
if (! is_file($claude)) {
    fwrite(STDERR, "docs index check: CLAUDE.md not found in {$root}\n");
    exit(1);
}

$lines = file($claude, FILE_IGNORE_NEW_LINES);
$inIndex = false;
$section = [];
foreach ($lines as $line) {
    if (preg_match('/^##\s+(.*?)\s*$/', $line, $m)) {
        $inIndex = strcasecmp($m[1], 'Docs index') === 0;

        continue;
    }
    if ($inIndex) {
        $section[] = $line;
    }
}

if ($section === []) {
    fwrite(STDERR, "docs index check: no \"Docs index\" section found in CLAUDE.md\n");
    exit(1);
}

preg_match_all('/\]\(([^)\s]+)\)/', implode("\n", $section), $matches);

$errors = [];
$linked = [];
foreach (array_unique($matches[1]) as $link) {
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $link) || str_starts_with($link, '#')) {
        continue;
    }
    $path = preg_replace('/[#?].*$/', '', $link);
    $normalized = ltrim(preg_replace('#^\./#', '', $path), '/');
    $linked[$normalized] = true;
    if (! is_file($root.'/'.$normalized)) {
        $errors[] = "Index link points to a missing file: {$link}";
    }
}

$docs = ['GLOSSARY.md'];
if (is_dir($root.'/docs')) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/docs', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'md') {
            $docs[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
}
sort($docs);

foreach ($docs as $doc) {
    if (is_file($root.'/'.$doc) && ! isset($linked[$doc])) {
        $errors[] = "Docs file is not linked from the index: {$doc}";
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Docs index check failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "  - {$error}\n");
    }
    exit(1);
}

echo "Docs index check passed.\n";
