<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use Tests\Browser\BrowserEnvironment;
use Tests\Browser\CreatesAppointments;
use Tests\Browser\XPathElementResolver;

abstract class DuskTestCase extends BaseTestCase
{
    use CreatesAppointments;

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            static::startChromeDriver(['--port=9515']);
        }
    }

    /**
     * Whether the browser runs in a container. Dusk's own check reads $_ENV only,
     * which misses LARAVEL_SAIL set in the shell.
     */
    protected static function runningInSail(): bool
    {
        return BrowserEnvironment::runningInSail();
    }

    /**
     * The address the browser opens: DUSK_APP_URL when a browser in a container
     * needs a different host, otherwise APP_URL.
     */
    protected function baseUrl(): string
    {
        return BrowserEnvironment::baseUrl(
            (string) config('app.url'),
            $_ENV['DUSK_APP_URL'] ?? getenv('DUSK_APP_URL'),
        );
    }

    /**
     * Send screenshots, console logs and page sources outside the repository.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $dir = static::artifactsDir();

        Browser::$storeScreenshotsAt = $dir.'/screenshots';
        Browser::$storeConsoleLogAt = $dir.'/console';
        Browser::$storeSourceAt = $dir.'/source';

        foreach ([Browser::$storeScreenshotsAt, Browser::$storeConsoleLogAt, Browser::$storeSourceAt] as $path) {
            if (! is_dir($path)) {
                mkdir($path, 0755, true);
            }
        }
    }

    /**
     * Remove the Appointments the test created while the app is still running, and
     * close the browser: Dusk keeps it for the whole class, so the next test would
     * start signed in and /login would send it to the dashboard.
     */
    protected function tearDown(): void
    {
        $this->deleteCreatedAppointments();

        static::closeAll();

        parent::tearDown();
    }

    /**
     * The folder browser artifacts are written to: DUSK_ARTIFACTS_DIR, or a
     * folder in the system temp directory. Never a path inside the repository.
     */
    public static function artifactsDir(): string
    {
        $dir = $_ENV['DUSK_ARTIFACTS_DIR'] ?? getenv('DUSK_ARTIFACTS_DIR') ?: sys_get_temp_dir().'/js-crm-dusk';

        return rtrim($dir, '/');
    }

    /**
     * The browser the tests use, which also takes an XPath wherever Dusk takes a selector.
     *
     * @param  RemoteWebDriver  $driver
     */
    protected function newBrowser($driver): Browser
    {
        return new Browser($driver, new XPathElementResolver($driver));
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }
}
