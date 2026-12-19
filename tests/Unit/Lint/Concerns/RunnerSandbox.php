<?php

declare(strict_types=1);

namespace Tests\Unit\Lint\Concerns;

use Symfony\Component\Process\Process;

/**
 * A throwaway folder for the runner tests. It holds a fake `bin` folder first on the PATH (for gh, claude,
 * docker and the like) and helpers to build temporary git repositories and to run bash in them. Nothing here
 * reads or writes the real repository's `.runner/` or the sibling folders of the real checkout. The processes the
 * helpers start also get RUNNER_PIDS_MARKER, so the runner's process count (runner_pids) ignores the runs another
 * person has going on this Mac.
 */
trait RunnerSandbox
{
    /** The real repository root, where the scripts under test live. */
    private string $repoRoot;

    /** A fresh temporary folder, with symlinks resolved so paths compare equal to what git prints. */
    private string $tmp;

    private function sandboxUp(string $prefix): void
    {
        $this->repoRoot = (string) realpath(__DIR__.'/../../../..');
        $base = (string) realpath(sys_get_temp_dir());
        $this->tmp = $base.'/'.$prefix.'-'.bin2hex(random_bytes(4));
        mkdir($this->tmp.'/bin', 0777, true);
    }

    private function sandboxDown(): void
    {
        (new Process(['rm', '-rf', $this->tmp]))->run();
    }

    /** Writes an executable /bin/sh script named $name into the sandbox's bin folder. */
    private function fakeBin(string $name, string $body): void
    {
        file_put_contents($this->tmp.'/bin/'.$name, "#!/bin/sh\n".$body);
        chmod($this->tmp.'/bin/'.$name, 0755);
    }

    /** Runs git in $cwd without the GIT_* variables a git hook would export. */
    private function git(string $cwd, string ...$args): string
    {
        $p = new Process(['git', ...$args], $cwd, $this->cleanEnv());
        $p->mustRun();

        return trim($p->getOutput());
    }

    /**
     * Makes a repository with one commit on main and an `origin` remote that points at itself, so `origin/main`
     * exists. The repository is a copy of RepoTemplate, which is built once per PHP process, so a test does not
     * repeat the git setup.
     */
    private function makeRepo(string $path): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        // An APFS clone on macOS and a reflink copy on Linux: the copy shares the template's blocks until it is written.
        $copy = PHP_OS_FAMILY === 'Darwin' ? ['cp', '-c', '-R'] : ['cp', '-R', '--reflink=auto'];
        (new Process([...$copy, RepoTemplate::path(), $path]))->mustRun();
        $this->git($path, 'remote', 'add', 'origin', $path);
    }

    /** @return array<string, string|false> */
    private function cleanEnv(): array
    {
        return [
            'GIT_DIR' => false,
            'GIT_WORK_TREE' => false,
            'GIT_INDEX_FILE' => false,
            'HOME' => $this->tmp,
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_SYSTEM' => '/dev/null',
            // Only a run whose command line holds this word counts as running (scripts/runner-lib.sh runner_pids).
            // No test starts such a run, so the sandbox never sees another run on the machine.
            'RUNNER_PIDS_MARKER' => 'lint-sandbox',
            // Lets the runner's settle wait go down to 0 (scripts/runner-paths.sh runner_settle_seconds). Only the tests set it.
            'RUNNER_TEST_SEAMS' => '1',
            // Copies of the template have no user.name or user.email in their config, so commits get the identity here.
            'GIT_AUTHOR_NAME' => 't',
            'GIT_AUTHOR_EMAIL' => 't@t',
            'GIT_COMMITTER_NAME' => 't',
            'GIT_COMMITTER_EMAIL' => 't@t',
        ];
    }

    /**
     * Runs $code in bash from $cwd with the fake bin folder first on the PATH.
     *
     * @param  array<string, string>  $env
     */
    private function bash(string $code, string $cwd, array $env = []): Process
    {
        $p = new Process(['bash', '-c', $code], $cwd, $env + [
            'PATH' => $this->tmp.'/bin:'.getenv('PATH'),
        ] + $this->cleanEnv());
        $p->run();

        return $p;
    }
}
