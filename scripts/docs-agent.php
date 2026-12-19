<?php

declare(strict_types=1);

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Pre-commit docs agent.
 *
 * When covered code is staged without its doc (see check-docs-stale.php), starts
 * a headless agent that updates the doc and the index, then stages its edits so
 * they land in the same commit. Blocks the commit (exit 1) when the agent times
 * out, fails, or leaves a doc stale. Does nothing when no covered code changed.
 *
 * The agent's tools are fixed below. It reads the repo and edits only the docs
 * and the index (CLAUDE.md). It has no shell, so it cannot commit or push.
 *
 * Runs from the lint-staged `*` entry in package.json (lint-staged appends the
 * staged file names, which are ignored).
 *
 * Usage: php scripts/docs-agent.php [--root=<dir>]
 * Environment:
 *   DOCS_AGENT_BIN      agent executable, default `claude` (overridden by the tests)
 *   DOCS_AGENT_TIMEOUT  seconds before the run is abandoned (fractions allowed, must be above 0), default 300
 */
require __DIR__.'/../vendor/autoload.php';

const ALLOWED_TOOLS = [
    'Read',
    'Glob',
    'Grep',
    'Edit(/docs/**)',
    'Write(/docs/**)',
    'Edit(/GLOSSARY.md)',
    'Write(/GLOSSARY.md)',
    'Edit(/CLAUDE.md)',
    'Write(/CLAUDE.md)',
];
const EDITABLE = ['#^docs/(?!adr/).+\.md$#', '#^GLOSSARY\.md$#', '#^CLAUDE\.md$#'];

$root = dirname(__DIR__);
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--root=')) {
        $root = rtrim(substr($arg, 7), '/');
    }
}
$bin = getenv('DOCS_AGENT_BIN') ?: 'claude';
// Symfony Process treats a timeout of 0 as no timeout and throws on a negative one, so only a finite number above 0 is used.
$timeoutSetting = (string) getenv('DOCS_AGENT_TIMEOUT');
$timeoutValid = is_numeric($timeoutSetting) && is_finite((float) $timeoutSetting) && (float) $timeoutSetting > 0;
$timeout = $timeoutValid ? (float) $timeoutSetting : 300.0;
if ($timeoutSetting !== '' && ! $timeoutValid) {
    fwrite(STDERR, "docs agent: DOCS_AGENT_TIMEOUT=\"{$timeoutSetting}\" is not a number above 0, using {$timeout} s\n");
}

function block(string $message): never
{
    fwrite(STDERR, "docs agent: {$message}\n");
    exit(1);
}

/** @param list<string> $command */
function run(array $command, string $root, ?float $timeout = null, ?string $input = null): Process
{
    $process = new Process($command, $root, null, $input, $timeout);
    $process->run();

    return $process;
}

function staleCheck(string $root): Process
{
    return run(['php', __DIR__.'/check-docs-stale.php', $root, '--staged'], $root);
}

$check = staleCheck($root);
if ($check->isSuccessful()) {
    exit(0);
}

$stale = [];
foreach (explode("\n", $check->getErrorOutput()) as $line) {
    if (preg_match('/^\s*- Update (\S+): it covers (.+)$/', $line, $m)) {
        $stale[$m[1]] = $m[2];
    }
}
if ($stale === []) {
    block("the staleness check failed for another reason:\n".$check->getErrorOutput());
}

$diff = run(['git', 'diff', '--cached', '--no-color'], $root)->getOutput();
$diff = strlen($diff) > 60000 ? substr($diff, 0, 60000)."\n[diff truncated]\n" : $diff;
$docList = implode("\n", array_map(fn ($doc, $files) => "- {$doc} (covers changed: {$files})", array_keys($stale), $stale));

$prompt = <<<PROMPT
A commit is changing code that these docs cover, without changing the docs:

{$docList}

Update each listed doc so it matches the staged change below, keeping its existing structure and tone.
If a doc is also listed in the docs index in CLAUDE.md and its one-line description is now wrong, update the index line.
Edit only what the change makes wrong. Do not touch GLOSSARY.md or docs/adr/. Do not edit code.
When done, reply with one line naming the files you edited.

Staged diff:

{$diff}
PROMPT;

$before = array_filter(explode("\n", run(['git', 'diff', '--name-only'], $root)->getOutput()));

fwrite(STDERR, 'docs agent: updating '.implode(', ', array_keys($stale))."...\n");
try {
    $agent = run([
        $bin, '-p',
        '--tools', 'Read,Glob,Grep,Edit,Write',
        '--allowedTools', implode(',', ALLOWED_TOOLS),
        '--permission-mode', 'dontAsk',
        '--no-session-persistence',
    ], $root, $timeout, $prompt);
} catch (ProcessTimedOutException) {
    block("timed out after {$timeout}s. Update ".implode(', ', array_keys($stale)).' by hand, stage it and commit again, or retry with a longer DOCS_AGENT_TIMEOUT.');
}
if (! $agent->isSuccessful()) {
    block('the agent failed (exit '.$agent->getExitCode().'). Update '.implode(', ', array_keys($stale)).' by hand and commit again.'."\n".trim($agent->getErrorOutput()));
}

$after = array_filter(explode("\n", run(['git', 'diff', '--name-only'], $root)->getOutput()));
$toStage = [];
foreach (array_values(array_diff($after, $before)) as $path) {
    $allowed = false;
    foreach (EDITABLE as $pattern) {
        $allowed = $allowed || preg_match($pattern, $path) === 1;
    }
    if (! $allowed) {
        block("the agent edited {$path}, which is outside the docs. Restore it with git checkout -- {$path} and commit again.");
    }
    $toStage[] = $path;
}
if ($toStage !== []) {
    $add = run(['git', 'add', '--', ...$toStage], $root);
    if (! $add->isSuccessful()) {
        block('git add failed: '.$add->getErrorOutput());
    }
}

// lint-staged runs its other tasks alongside this one, so format and index-check the agent's edits here.
if ($toStage !== [] && is_file($root.'/node_modules/.bin/prettier')) {
    $format = run([$root.'/node_modules/.bin/prettier', '--write', ...$toStage], $root);
    if (! $format->isSuccessful()) {
        block("formatting the agent's edits failed:\n".$format->getErrorOutput());
    }
    run(['git', 'add', '--', ...$toStage], $root);
}
$index = run(['php', __DIR__.'/check-docs-index.php', $root], $root);
if ($toStage !== [] && ! $index->isSuccessful()) {
    block("the agent's edits break the docs index. Fix it by hand and commit again.\n".$index->getErrorOutput().$index->getOutput());
}

$recheck = staleCheck($root);
if (! $recheck->isSuccessful()) {
    block("the agent left docs stale. Update them by hand and commit again.\n".$recheck->getErrorOutput());
}

echo 'docs agent: staged '.($toStage === [] ? 'no changes' : implode(', ', $toStage))."\n";
