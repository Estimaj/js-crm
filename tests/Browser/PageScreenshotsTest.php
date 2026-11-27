<?php

namespace Tests\Browser;

use InvalidArgumentException;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Screenshots every page in plan.json (in the runner's state folder) at
 * desktop and phone width, signed in with the testing login that seeding
 * creates in local and testing. Images go to the state folder only.
 */
class PageScreenshotsTest extends DuskTestCase
{
    private const WIDTHS = [
        'desktop' => [1280, 800],
        'phone' => [390, 844],
    ];

    public function test_each_page_in_the_plan_is_screenshotted_at_each_width(): void
    {
        try {
            $plan = PagePlan::fromFile(static::artifactsDir().'/plan.json');
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage());
        }

        $expected = [];

        foreach ($plan->pages() as $entry) {
            foreach (array_keys(self::WIDTHS) as $width) {
                $name = PagePlan::imageName($entry['page'], $width);
                $path = static::artifactsDir().'/screenshots/'.$name.'.png';

                // A stale file from an earlier run must not satisfy the assertion.
                if (is_file($path)) {
                    unlink($path);
                }

                $expected[] = $path;
            }
        }

        $this->browse(function (Browser $browser) use ($plan) {
            $browser->resize(...self::WIDTHS['desktop'])
                ->visit('/login')
                ->waitFor('form')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15);

            foreach ($plan->pages() as $entry) {
                foreach (self::WIDTHS as $width => [$w, $h]) {
                    $browser->resize($w, $h)
                        ->visit($entry['path'])
                        ->pause(500)
                        ->screenshot(PagePlan::imageName($entry['page'], $width));
                }
            }
        });

        foreach ($expected as $path) {
            $this->assertFileExists($path);
        }
    }
}
