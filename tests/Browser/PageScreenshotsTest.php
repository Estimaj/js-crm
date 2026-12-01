<?php

namespace Tests\Browser;

use InvalidArgumentException;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Screenshots every page in plan.json (in the runner's state folder) at
 * desktop and phone width, signed in with the testing login that seeding
 * creates in local and testing. Every page is visited at each width.
 * Images go to the state folder only.
 */
class PageScreenshotsTest extends DuskTestCase
{
    private const WIDTHS = [
        'desktop' => [1280, 800],
        'phone' => [390, 844],
    ];

    /**
     * The database state this pass runs in, set by the runner: empty or demo.
     */
    private function screenshotState(): string
    {
        $state = $_ENV['DUSK_SCREENSHOT_STATE'] ?? getenv('DUSK_SCREENSHOT_STATE') ?: '';

        if (! in_array($state, PagePlan::STATES, true)) {
            $this->fail('Set DUSK_SCREENSHOT_STATE to '.implode(' or ', PagePlan::STATES).'. The runner sets it for each pass.');
        }

        return $state;
    }

    public function test_each_page_in_the_plan_is_screenshotted_at_each_width(): void
    {
        $state = $this->screenshotState();

        try {
            $plan = PagePlan::fromFile(static::artifactsDir().'/plan.json');
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage());
        }

        $pages = $plan->pages();
        $expected = [];

        foreach ($pages as $entry) {
            foreach (array_keys(self::WIDTHS) as $width) {
                $name = PagePlan::screenshotName($state, $entry['page'], $width);
                $path = static::artifactsDir().'/screenshots/'.$name.'.png';

                // A stale file from an earlier run must not satisfy the assertion.
                if (is_file($path)) {
                    unlink($path);
                }

                $expected[] = $path;
            }
        }

        $this->browse(function (Browser $browser) use ($pages, $state) {
            $browser->resize(...self::WIDTHS['desktop'])
                ->visit('/login')
                ->waitFor('form')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15);

            foreach ($pages as $entry) {
                foreach (self::WIDTHS as $width => [$w, $h]) {
                    $browser->resize($w, $h)
                        ->visit($entry['path'])
                        ->pause(500)
                        ->screenshot(PagePlan::screenshotName($state, $entry['page'], $width));
                }
            }
        });

        foreach ($expected as $path) {
            $this->assertFileExists($path);
        }
    }
}
