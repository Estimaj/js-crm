<?php

declare(strict_types=1);

/**
 * Detects docs that went stale: covered code changed without its doc.
 *
 * A doc opts in by declaring the code it covers in front matter:
 *
 *     ---
 *     covers:
 *       - app/Providers/**
 *       - phpstan.neon
 *     ---
 *
 * Patterns are paths relative to the repo root. `*` matches within one folder,
 * `**` matches across folders,
 * including none (a pattern `app/` + `**` + `/Foo.php` matches `app/Foo.php`). Docs without a `covers` list are never checked.
 * When a changed file matches a doc's patterns and the doc itself is not in the
 * same change, the check fails and names the doc.
 *
 * Usage: php scripts/check-docs-stale.php [root] [--staged | --base=<ref> | --files=a,b]
 *   --staged     files staged in git (default, used by pre-commit)
 *   --base=<ref> files changed since the merge-base with <ref> (used by CI)
 *   --files=a,b  an explicit list of changed files (used by the fixture tests)
 * Exits 0 when no covered change is missing its doc, 1 with one message per doc.
 * Other arguments are ignored: lint-staged appends staged file names.
 */
$root = dirname(__DIR__);
$mode = 'staged';
$value = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--staged') {
        $mode = 'staged';
    } elseif (str_starts_with($arg, '--base=')) {
        $mode = 'base';
        $value = substr($arg, 7);
    } elseif (str_starts_with($arg, '--files=')) {
        $mode = 'files';
        $value = substr($arg, 8);
    } elseif (! str_starts_with($arg, '--') && is_dir($arg)) {
        $root = $arg;
    }
}
$root = rtrim($root, '/');

function fail(string $message): never
{
    fwrite(STDERR, "docs staleness check: {$message}\n");
    exit(1);
}

/** @param list<string> $args */
function git(string $root, array $args): array
{
    $command = 'git -C '.escapeshellarg($root).' '.implode(' ', array_map('escapeshellarg', $args)).' 2>&1';
    exec($command, $output, $code);
    if ($code !== 0) {
        fail('git '.implode(' ', $args)." failed:\n".implode("\n", $output));
    }

    return $output;
}

$changed = match ($mode) {
    'files' => array_values(array_filter(explode(',', (string) $value))),
    'base' => git($root, ['diff', '--name-only', "{$value}...HEAD"]),
    default => git($root, ['diff', '--cached', '--name-only']),
};
$changed = array_flip($changed);

function toRegex(string $pattern): string
{
    $regex = '';
    $length = strlen($pattern);
    for ($i = 0; $i < $length; $i++) {
        if ($pattern[$i] === '*') {
            if (($pattern[$i + 1] ?? '') === '*') {
                $i++;
                if (($pattern[$i + 1] ?? '') === '/') {
                    $i++;
                    $regex .= '(?:.*/)?';
                } else {
                    $regex .= '.*';
                }
            } else {
                $regex .= '[^/]*';
            }
        } else {
            $regex .= preg_quote($pattern[$i], '#');
        }
    }

    return '#^'.$regex.'$#';
}

/** @return list<string> The `covers` patterns of a doc, empty when it has none. */
function covers(string $file): array
{
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    $lines = $lines === false ? [] : array_map(static fn (string $line): string => rtrim($line, "\r"), $lines);
    if (($lines[0] ?? '') !== '---') {
        return [];
    }
    $patterns = [];
    $inCovers = false;
    foreach (array_slice($lines, 1) as $line) {
        if ($line === '---') {
            break;
        }
        if (preg_match('/^covers:\s*$/', $line)) {
            $inCovers = true;
        } elseif ($inCovers && preg_match('/^\s+-\s+(.+?)\s*$/', $line, $m)) {
            $patterns[] = trim($m[1], '"\'');
        } else {
            $inCovers = false;
        }
    }

    return $patterns;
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

$errors = [];
foreach ($docs as $doc) {
    if (! is_file($root.'/'.$doc) || isset($changed[$doc])) {
        continue;
    }
    $patterns = covers($root.'/'.$doc);
    $hits = [];
    foreach (array_keys($changed) as $path) {
        foreach ($patterns as $pattern) {
            if (preg_match(toRegex($pattern), (string) $path)) {
                $hits[] = $path;
                break;
            }
        }
    }
    if ($hits !== []) {
        $errors[] = "Update {$doc}: it covers ".implode(', ', $hits);
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Docs staleness check failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "  - {$error}\n");
    }
    exit(1);
}

echo "Docs staleness check passed.\n";
