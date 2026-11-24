<?php

declare(strict_types=1);

/**
 * Writes the layer grades into the "Layers" section of docs/quality.md.
 *
 * Backend: static analysis (PHPStan), code style (Pint) and line coverage.
 * Frontend: lint (ESLint) and type checks (tsc) only.
 *
 * A: all checks pass and, for the backend, line coverage is 80% or more.
 * B: all checks pass and coverage is 50 to 79% (backend only).
 * C: a check fails, or coverage is under 50%.
 * The frontend has no coverage input, so it grades A or C.
 *
 * Usage: php scripts/generate-quality.php [root] [--results=<file.json>]
 *   --results=<file>  read the check results from JSON instead of running the tools
 *                     (used by the fixture tests):
 *                     {"backend":{"phpstan":true,"pint":true,"coverage":85.0},
 *                      "frontend":{"eslint":true,"tsc":true}}
 * Rewrites the text between the layers markers in docs/quality.md.
 * Exits 0 on success, 1 when a check could not be run or the doc has no markers.
 */
const START = '<!-- quality:layers:start -->';
const END = '<!-- quality:layers:end -->';

/** @param list<bool> $checks */
function grade(array $checks, ?float $coverage = null): string
{
    if (in_array(false, $checks, true)) {
        return 'C';
    }
    if ($coverage === null || $coverage >= 80) {
        return 'A';
    }

    return $coverage >= 50 ? 'B' : 'C';
}

function fail(string $message): never
{
    fwrite(STDERR, "quality generator: {$message}\n");
    exit(1);
}

/** @return array{0:int,1:string} */
function run(string $root, string $command): array
{
    exec('cd '.escapeshellarg($root).' && '.$command.' 2>&1', $output, $code);

    return [$code, implode("\n", $output)];
}

function status(bool $ok): string
{
    return $ok ? 'pass' : 'fail';
}

/** @return array{backend:array{phpstan:bool,pint:bool,coverage:float},frontend:array{eslint:bool,tsc:bool}} */
function collect(string $root): array
{
    [$phpstan] = run($root, 'composer analyse');
    [$pint] = run($root, 'composer lint');
    [$testCode, $testOutput] = run($root, './vendor/bin/phpunit --coverage-text');
    if (! preg_match('/^\s*Lines:\s+([\d.]+)%/m', $testOutput, $m)) {
        fail("could not read line coverage from phpunit (exit {$testCode}); is a coverage driver loaded?");
    }
    [$eslint] = run($root, 'npm run --silent lint');
    [$tsc] = run($root, 'npm run --silent typecheck');

    return [
        'backend' => ['phpstan' => $phpstan === 0, 'pint' => $pint === 0, 'coverage' => (float) $m[1]],
        'frontend' => ['eslint' => $eslint === 0, 'tsc' => $tsc === 0],
    ];
}

$root = dirname(__DIR__);
$resultsFile = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--results=')) {
        $resultsFile = substr($arg, 10);
    } elseif (! str_starts_with($arg, '--') && is_dir($arg)) {
        $root = $arg;
    }
}
$root = rtrim($root, '/');

$doc = $root.'/docs/quality.md';
$text = is_file($doc) ? file_get_contents($doc) : false;
if ($text === false || ! str_contains($text, START) || ! str_contains($text, END)) {
    fail('docs/quality.md needs the '.START.' and '.END.' markers');
}

if ($resultsFile !== null) {
    $json = is_file($resultsFile) ? file_get_contents($resultsFile) : false;
    $results = $json === false ? null : json_decode($json, true);
    if (! is_array($results)) {
        fail("cannot read results from {$resultsFile}");
    }
} else {
    $results = collect($root);
}

$b = $results['backend'];
$f = $results['frontend'];
$backend = grade([$b['phpstan'], $b['pint']], (float) $b['coverage']);
$frontend = grade([$f['eslint'], $f['tsc']]);
$coverage = rtrim(rtrim(number_format((float) $b['coverage'], 1, '.', ''), '0'), '.');

$section = START."\n"
    ."| Layer    | Grade | Checks |\n"
    ."| -------- | ----- | ------ |\n"
    .'| Backend  | '.$backend.'     | static analysis '.status($b['phpstan']).', code style '.status($b['pint']).', line coverage '.$coverage."% |\n"
    .'| Frontend | '.$frontend.'     | lint '.status($f['eslint']).', type check '.status($f['tsc'])." |\n"
    .END;

$start = strpos($text, START);
$end = strpos($text, END) + strlen(END);
file_put_contents($doc, substr($text, 0, $start).$section.substr($text, $end));
echo "Quality grades written: backend {$backend}, frontend {$frontend}.\n";
