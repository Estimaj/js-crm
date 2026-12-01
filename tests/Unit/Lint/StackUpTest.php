<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs scripts/stack-up.sh against fake docker, gh, lsof and curl commands.
 */
final class StackUpTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/stack-up-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/bin', 0777, true);
        mkdir($this->dir.'/My Tree');
        mkdir($this->dir.'/My Tree/node_modules');
        $this->env("APP_ENV=local\nAPP_URL=http://localhost\n");
        $this->fake('docker', 'echo "docker $*" >> "$FAKE_DIR/calls"; [ "$1" = info ] && exit ${FAKE_DOCKER_INFO_EXIT:-0}; exit 0');
        $this->fake('gh', 'echo "gh version ${FAKE_GH_VERSION:-2.60.1} (2025-01-01)"');
        $this->fake('npm', 'echo "npm $*" >> "$FAKE_DIR/calls"');
        $this->fake('curl', 'echo "curl $*" >> "$FAKE_DIR/calls"');
        $this->fake('lsof', 'for p in ${FAKE_BUSY:-}; do echo "n*:$p"; done');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    private function fake(string $name, string $body): void
    {
        file_put_contents($this->dir.'/bin/'.$name, "#!/bin/sh\n$body\n");
        chmod($this->dir.'/bin/'.$name, 0755);
    }

    private function env(string $contents): void
    {
        file_put_contents($this->dir.'/My Tree/.env', $contents);
    }

    private function envValue(string $key): ?string
    {
        foreach (file($this->dir.'/My Tree/.env', FILE_IGNORE_NEW_LINES) as $line) {
            if (str_starts_with($line, $key.'=')) {
                return substr($line, strlen($key) + 1);
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function up(array $extra = [], string ...$args): Process
    {
        $p = new Process(['bash', realpath(__DIR__.'/../../../scripts/stack-up.sh'), ...$args], null, $extra + [
            'PATH' => $this->dir.'/bin:'.getenv('PATH'),
            'FAKE_DIR' => $this->dir,
            'STACK_ROOT' => $this->dir.'/My Tree',
            'STACK_RETRY_SLEEP' => '0',
        ]);
        $p->run();

        return $p;
    }

    private function calls(): string
    {
        return is_file($this->dir.'/calls') ? (string) file_get_contents($this->dir.'/calls') : '';
    }

    public function test_it_refuses_to_run_in_the_primary_checkout(): void
    {
        mkdir($this->dir.'/My Tree/.git');

        $p = $this->up();

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('primary checkout', $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_it_copes_with_nothing_listening(): void
    {
        $this->fake('lsof', 'exit 1');

        $p = $this->up();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('8000', $this->envValue('APP_PORT'));
    }

    public function test_it_stops_when_docker_is_not_running(): void
    {
        $p = $this->up(['FAKE_DOCKER_INFO_EXIT' => '1']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('Docker is not running', $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
        $this->assertNull($this->envValue('APP_PORT'));
    }

    public function test_it_refuses_an_environment_other_than_local_or_testing(): void
    {
        $this->env("APP_ENV=production\n");

        $p = $this->up();

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString("APP_ENV is 'production'", $p->getErrorOutput());
        $this->assertSame('', $this->calls());
    }

    public function test_it_stops_when_the_github_cli_is_older_than_the_minimum(): void
    {
        $p = $this->up(['FAKE_GH_VERSION' => '2.39.9']);

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('The GitHub CLI is 2.39.9', $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
    }

    public function test_it_stops_when_node_modules_is_missing(): void
    {
        rmdir($this->dir.'/My Tree/node_modules');

        $p = $this->up();

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('node_modules not found', $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
    }

    public function test_preflight_runs_the_checks_and_starts_nothing(): void
    {
        $p = $this->up([], 'preflight');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
        $this->assertNull($this->envValue('APP_PORT'));
    }

    public function test_preflight_fails_with_the_same_message_as_a_start(): void
    {
        $p = $this->up(['FAKE_DOCKER_INFO_EXIT' => '1'], 'preflight');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('Docker is not running', $p->getErrorOutput());
    }

    public function test_preflight_writes_the_sail_dusk_settings_a_new_worktree_lacks(): void
    {
        $p = $this->up([], 'preflight');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('1', $this->envValue('LARAVEL_SAIL'));
        $this->assertSame('http://localhost:4444', $this->envValue('DUSK_DRIVER_URL'));
        $this->assertSame('http://host.docker.internal:8000', $this->envValue('DUSK_APP_URL'));
    }

    public function test_preflight_keeps_sail_dusk_settings_that_are_already_set(): void
    {
        $this->env("APP_ENV=local\nLARAVEL_SAIL=1\nDUSK_DRIVER_URL=http://localhost:4455\nDUSK_APP_URL=http://host.docker.internal:8007\n");

        $p = $this->up([], 'preflight');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('http://localhost:4455', $this->envValue('DUSK_DRIVER_URL'));
        $this->assertSame('http://host.docker.internal:8007', $this->envValue('DUSK_APP_URL'));
        $this->assertStringContainsString('http://localhost:4455/status', $this->calls());
    }

    public function test_preflight_reports_a_selenium_container_that_does_not_answer_as_an_environment_fault(): void
    {
        $this->fake('curl', 'echo "curl $*" >> "$FAKE_DIR/calls"; exit 7');

        $p = $this->up([], 'preflight');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('Environment fault: the Selenium container does not answer at http://localhost:4444', $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
    }

    public function test_it_accepts_a_github_cli_at_the_minimum(): void
    {
        $p = $this->up(['FAKE_GH_VERSION' => '2.40.0']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
    }

    public function test_it_picks_ports_that_are_not_listening_and_writes_them(): void
    {
        $p = $this->up(['FAKE_BUSY' => '8000 8001 5173 3306 3307']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('8002', $this->envValue('APP_PORT'));
        $this->assertSame('5174', $this->envValue('VITE_PORT'));
        $this->assertSame('3308', $this->envValue('FORWARD_DB_PORT'));
        $this->assertSame('http://localhost:8002', $this->envValue('APP_URL'));
    }

    public function test_it_moves_the_browser_address_with_the_app_port(): void
    {
        $this->env("APP_ENV=local\nAPP_URL=http://localhost\nDUSK_APP_URL=http://host.docker.internal:8000\n");

        $p = $this->up(['FAKE_BUSY' => '8000']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('8001', $this->envValue('APP_PORT'));
        $this->assertSame('http://host.docker.internal:8001', $this->envValue('DUSK_APP_URL'));
    }

    public function test_it_leaves_a_browser_address_without_a_port_alone(): void
    {
        $this->env("APP_ENV=local\nAPP_URL=http://localhost\nDUSK_APP_URL=http://host.docker.internal\n");

        $p = $this->up(['FAKE_BUSY' => '8000']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('http://host.docker.internal', $this->envValue('DUSK_APP_URL'));
    }

    public function test_the_default_browser_address_moves_with_the_port_chosen(): void
    {
        $p = $this->up(['FAKE_BUSY' => '8000']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('http://host.docker.internal:8001', $this->envValue('DUSK_APP_URL'));
    }

    public function test_it_skips_ports_already_set_in_the_environment_settings(): void
    {
        $this->env("APP_ENV=testing\nAPP_PORT=8000\nVITE_PORT=5173\nFORWARD_DB_PORT=3306\n");

        $p = $this->up();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('8001', $this->envValue('APP_PORT'));
        $this->assertSame('5174', $this->envValue('VITE_PORT'));
        $this->assertSame('3307', $this->envValue('FORWARD_DB_PORT'));
    }

    public function test_it_names_the_stack_after_the_worktree_and_migrates_and_checks_login(): void
    {
        $p = $this->up();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertSame('js-crm-my-tree', $this->envValue('COMPOSE_PROJECT_NAME'));
        $calls = $this->calls();
        $this->assertStringContainsString('docker compose -p js-crm-my-tree', $calls);
        $this->assertStringContainsString('up -d --build --wait', $calls);
        $this->assertStringContainsString('npm run build', $calls);
        $this->assertLessThan(strpos($calls, 'docker compose -p'), strpos($calls, 'npm run build'));
        $this->assertStringContainsString('php artisan migrate --seed --force', $calls);
        $this->assertStringContainsString('curl -fsS -o /dev/null http://localhost:8000/login', $calls);
    }

    public function test_a_start_loads_the_testing_login_only_so_the_app_starts_empty(): void
    {
        $p = $this->up();

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringContainsString('php artisan migrate --seed --force', $this->calls());
        $this->assertStringNotContainsString('DemoSeeder', $this->calls());
    }

    public function test_demo_data_mode_resets_the_running_stack_then_loads_the_demo_data_and_starts_nothing(): void
    {
        $p = $this->up([], 'demo-data');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $calls = $this->calls();
        $this->assertStringContainsString('php artisan migrate:fresh --seed --force', $calls);
        $this->assertStringContainsString('php artisan db:seed --class=DemoSeeder --force', $calls);
        // DemoSeeder skips when a client exists, so the reset comes first.
        $this->assertLessThan(strpos($calls, 'DemoSeeder'), strpos($calls, 'migrate:fresh'));
        $this->assertStringNotContainsString('up -d', $calls);
        $this->assertStringNotContainsString('npm run build', $calls);
        $this->assertStringNotContainsString('/login', $calls);
    }

    public function test_demo_data_mode_fails_when_the_demo_data_does_not_load(): void
    {
        $this->fake('docker', 'echo "docker $*" >> "$FAKE_DIR/calls"; [ "$1" = info ] && exit 0; case "$*" in *db:seed*) exit 1 ;; esac; exit 0');

        $p = $this->up([], 'demo-data');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('The demo data did not load', $p->getErrorOutput());
    }

    public function test_demo_data_mode_fails_and_loads_nothing_when_the_reset_fails(): void
    {
        $this->fake('docker', 'echo "docker $*" >> "$FAKE_DIR/calls"; [ "$1" = info ] && exit 0; case "$*" in *migrate:fresh*) exit 1 ;; esac; exit 0');

        $p = $this->up([], 'demo-data');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('The database did not reset', $p->getErrorOutput());
        $this->assertStringNotContainsString('DemoSeeder', $this->calls());
    }

    public function test_an_unknown_argument_is_refused(): void
    {
        $p = $this->up([], 'seed-everything');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('unknown argument: seed-everything', $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
    }

    public function test_it_fails_when_the_login_page_never_answers(): void
    {
        $this->fake('curl', 'case "$*" in *4444*) exit 0 ;; *) exit 22 ;; esac');

        $p = $this->up();

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('The login page did not answer', $p->getErrorOutput());
    }

    /** A fake curl that serves the Inertia login page, and answers each asset with $assetCode (JS gets $jsCode). */
    private function serveLogin(string $page = '<div id="app" data-page="{&quot;component&quot;:&quot;auth\/login&quot;}"></div><link href="http://localhost/build/assets/app.css"><script src="/build/assets/app.js"></script>', string $jsCode = '200'): void
    {
        file_put_contents($this->dir.'/page.html', $page);
        $this->fake('curl', 'case "$*" in *http_code*) case "$*" in *app.js*) printf %s '.$jsCode.' ;; *) printf 200 ;; esac ;; *) cat "$FAKE_DIR/page.html" ;; esac');
    }

    public function test_verify_login_passes_when_the_form_renders_and_every_asset_answers_200(): void
    {
        $this->serveLogin();

        $p = $this->up([], 'verify-login');

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertStringNotContainsString('docker compose', $this->calls());
    }

    public function test_verify_login_fails_naming_an_asset_that_returns_404(): void
    {
        $this->serveLogin(jsCode: '404');

        $p = $this->up([], 'verify-login');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('http://localhost/build/assets/app.js, which returned 404', $p->getErrorOutput());
    }

    public function test_verify_login_fails_when_the_login_form_does_not_render(): void
    {
        $this->serveLogin('<html>Server Error</html>');

        $p = $this->up([], 'verify-login');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('did not render the login form', $p->getErrorOutput());
    }

    public function test_verify_login_fails_when_the_page_references_no_built_assets(): void
    {
        $this->serveLogin('<div data-page="{&quot;component&quot;:&quot;auth\/login&quot;}"></div>');

        $p = $this->up([], 'verify-login');

        $this->assertNotSame(0, $p->getExitCode());
        $this->assertStringContainsString('references no built assets', $p->getErrorOutput());
    }
}
