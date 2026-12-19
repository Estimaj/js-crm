<?php

declare(strict_types=1);

namespace Tests\Unit\Lint\Concerns;

use Symfony\Component\Process\Process;

/**
 * One git repository with one commit on main and origin/main set, built once per PHP process. RunnerSandbox::makeRepo
 * copies it for each test instead of building a repository per test. Nothing writes to the template after it is built:
 * each copy is an APFS clone on macOS or a reflink copy on Linux, so a change in one copy is seen by neither the template
 * nor another copy. The folder name carries the process id and a random suffix, so parallel PHPUnit processes never
 * share a template, and the folder is removed when the process ends.
 */
final class RepoTemplate
{
    private static ?string $path = null;

    /** The template repository. Do not write to it: copy it. */
    public static function path(): string
    {
        if (self::$path !== null) {
            return self::$path;
        }

        $root = (string) realpath(sys_get_temp_dir()).'/js-crm-lint-template-'.getmypid().'-'.bin2hex(random_bytes(4));
        $repo = $root.'/repo';
        mkdir($repo, 0777, true);
        register_shutdown_function(static function () use ($root): void {
            (new Process(['rm', '-rf', $root]))->run();
        });

        // HOME and the global and system config are pointed away from the developer's own git configuration.
        $env = [
            'GIT_DIR' => false,
            'GIT_WORK_TREE' => false,
            'GIT_INDEX_FILE' => false,
            'HOME' => $root,
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_SYSTEM' => '/dev/null',
        ];
        $git = static function (string ...$args) use ($repo, $env): void {
            (new Process(['git', ...$args], $repo, $env))->mustRun();
        };

        (new Process(['git', 'init', '-q', '-b', 'main', $repo], null, $env))->mustRun();
        file_put_contents($repo.'/README.md', 'x');
        $git('add', '-A');
        $git('-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', 'x');
        // origin/main is a remote-tracking ref in the template, so every copy has it without a fetch.
        $git('update-ref', 'refs/remotes/origin/main', 'HEAD');

        self::$path = $repo;

        return $repo;
    }
}
