<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;

abstract class DuskTestCase extends BaseTestCase
{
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
     * The folder browser artifacts are written to: DUSK_ARTIFACTS_DIR, or a
     * folder in the system temp directory. Never a path inside the repository.
     */
    public static function artifactsDir(): string
    {
        $dir = $_ENV['DUSK_ARTIFACTS_DIR'] ?? getenv('DUSK_ARTIFACTS_DIR') ?: sys_get_temp_dir().'/js-crm-dusk';

        return rtrim($dir, '/');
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
