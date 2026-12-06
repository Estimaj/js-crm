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
 * Rewrites the text between the layers and domains markers in docs/quality.md.
 *
 * Domains: scripts/quality-domains.json (under the root) maps each glossary domain to
 * "files" patterns (code, including migrations) and "tests" patterns. Patterns are
 * root-relative globs where * stays inside a folder and ** crosses folders.
 * Not started: no file matches "files". C: files but no matching test. B: files and
 * tests, but the backend layer is not A. A: files and tests, and the backend layer is A.
 * The checks run in parallel and the elapsed time is printed.
 * Exits 0 on success, 1 when a check could not be run or the doc has no markers.
 */
const START = '<!-- quality:layers:start -->';
const END = '<!-- quality:layers:end -->';
const DOMAINS_START = '<!-- quality:domains:start -->';
const DOMAINS_END = '<!-- quality:domains:end -->';
const SKIPPED_DIRS = ['.git', '.claude', '.runner', 'vendor', 'node_modules', 'storage', 'bootstrap/cache', 'public/build'];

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

function globToRegex(string $glob): string
{
    $regex = '';
    $length = strlen($glob);
    for ($i = 0; $i < $length; $i++) {
        $char = $glob[$i];
        if ($char === '*' && ($glob[$i + 1] ?? '') === '*') {
            $i++;
            if (($glob[$i + 1] ?? '') === '/') {
                $i++;
                $regex .= '(?:.*/)?';
            } else {
                $regex .= '.*';
            }
        } elseif ($char === '*') {
            $regex .= '[^/]*';
        } else {
            $regex .= preg_quote($char, '#');
        }
    }

    return '#^'.$regex.'$#';
}

/** @return list<string> root-relative file paths */
function listFiles(string $root): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        function (SplFileInfo $file) use ($root): bool {
            $relative = ltrim(substr($file->getPathname(), strlen($root)), '/');

            return ! in_array($relative, SKIPPED_DIRS, true);
        },
    ));
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $files[] = ltrim(substr($file->getPathname(), strlen($root)), '/');
        }
    }

    return $files;
}

/**
 * @param  list<string>  $patterns
 * @param  list<string>  $files
 */
function countMatches(array $patterns, array $files): int
{
    $regexes = array_map(globToRegex(...), $patterns);

    return count(array_filter($files, function (string $file) use ($regexes): bool {
        foreach ($regexes as $regex) {
            if (preg_match($regex, $file) === 1) {
                return true;
            }
        }

        return false;
    }));
}

function domainGrade(int $files, int $tests, string $backend): string
{
    if ($files === 0) {
        return 'not started';
    }
    if ($tests === 0) {
        return 'C';
    }

    return $backend === 'A' ? 'A' : 'B';
}

function replaceBetween(string $text, string $start, string $end, string $replacement): string
{
    $from = strpos($text, $start);
    $to = strpos($text, $end) + strlen($end);

    return substr($text, 0, $from).$replacement.substr($text, $to);
}

function fail(string $message): never
{
    fwrite(STDERR, "quality generator: {$message}\n");
    exit(1);
}

/**
 * Runs the commands at the same time and waits for all of them.
 *
 * @param  array<string, string>  $commands  shell commands by name
 * @return array<string, array{0:int,1:string}> exit code and output by name
 */
function runParallel(string $root, array $commands): array
{
    $running = [];
    foreach ($commands as $name => $command) {
        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $root);
        if (! is_resource($process)) {
            fail("could not start {$name}");
        }
        stream_set_blocking($pipes[1], false);
        $running[$name] = ['process' => $process, 'pipe' => $pipes[1], 'output' => ''];
    }

    $results = [];
    while ($running !== []) {
        foreach ($running as $name => &$job) {
            $job['output'] .= (string) stream_get_contents($job['pipe']);
            if (feof($job['pipe'])) {
                fclose($job['pipe']);
                $results[$name] = [proc_close($job['process']), $job['output']];
                unset($running[$name]);
            }
        }
        unset($job);
        if ($running !== []) {
            usleep(20000);
        }
    }

    return $results;
}

function status(bool $ok): string
{
    return $ok ? 'pass' : 'fail';
}

/** @return array{backend:array{phpstan:bool,pint:bool,coverage:float},frontend:array{eslint:bool,tsc:bool}} */
function collect(string $root): array
{
    $ran = runParallel($root, [
        'phpstan' => 'composer analyse',
        'pint' => 'composer lint',
        'phpunit' => './vendor/bin/phpunit --coverage-text --colors=never',
        'eslint' => 'npm run --silent lint',
        'tsc' => 'npm run --silent typecheck',
    ]);
    [$testCode, $testOutput] = $ran['phpunit'];
    if (! preg_match('/^\s*Lines:\s+([\d.]+)%/m', $testOutput, $m)) {
        fail("could not read line coverage from phpunit (exit {$testCode}); is a coverage driver loaded?");
    }
    $phpstan = $ran['phpstan'][0];
    $pint = $ran['pint'][0];
    $eslint = $ran['eslint'][0];
    $tsc = $ran['tsc'][0];

    return [
        'backend' => ['phpstan' => $phpstan === 0, 'pint' => $pint === 0, 'coverage' => (float) $m[1]],
        'frontend' => ['eslint' => $eslint === 0, 'tsc' => $tsc === 0],
    ];
}

$started = microtime(true);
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
foreach ([START, END, DOMAINS_START, DOMAINS_END] as $marker) {
    if ($text === false || ! str_contains($text, $marker)) {
        fail("docs/quality.md needs the {$marker} marker");
    }
}
$configFile = $root.'/scripts/quality-domains.json';
$config = is_file($configFile) ? json_decode((string) file_get_contents($configFile), true) : null;
if (! is_array($config)) {
    fail('cannot read scripts/quality-domains.json');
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

$allFiles = listFiles($root);
$rows = '';
foreach ($config as $name => $patterns) {
    $files = countMatches($patterns['files'] ?? [], $allFiles);
    $tests = countMatches($patterns['tests'] ?? [], $allFiles);
    $rows .= '| '.str_pad($name, 10).' | '.str_pad(domainGrade($files, $tests, $backend), 11)." | {$files} files, {$tests} tests |\n";
}
$domains = DOMAINS_START."\n"
    ."| Domain     | Grade       | Matching |\n"
    ."| ---------- | ----------- | -------- |\n"
    .$rows
    .DOMAINS_END;

$text = replaceBetween($text, START, END, $section);
$text = replaceBetween($text, DOMAINS_START, DOMAINS_END, $domains);
file_put_contents($doc, $text);
printf("Quality grades written: backend %s, frontend %s (%.1fs).\n", $backend, $frontend, microtime(true) - $started);
