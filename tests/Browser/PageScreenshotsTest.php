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
 *
 * At phone width a page must also fit: the test fails and names every page
 * that is wider than the window, or has a table wider than the box that holds it.
 */
class PageScreenshotsTest extends DuskTestCase
{
    private const WIDTHS = [
        'desktop' => [1280, 800],
        'phone' => [390, 844],
    ];

    /**
     * Reports whether the visited page is wider than the window, and how many tables are
     * wider than their box. A table in TableCard scrolls inside its own wrapper, so the page
     * can look whole while the table is cut off: the wrapper is what gets checked. A wrapper
     * marked data-scroll="intentional" (TableCard's scrollable prop) is meant to scroll sideways,
     * so its tables are skipped; the page-level check below stays strict.
     * WebDriver runs the script as a function body, so it must return its value.
     */
    private const OVERFLOW_SCRIPT = <<<'JS'
return (() => {
    const viewport = document.documentElement.clientWidth;
    const scrollsSideways = (el) => ['auto', 'scroll', 'hidden'].includes(getComputedStyle(el).overflowX);
    const wideTables = [...document.querySelectorAll('table')].filter((table) => {
        let box = table.parentElement;
        while (box && !scrollsSideways(box)) box = box.parentElement;
        if (box && box.dataset.scroll === 'intentional') return false;
        return box ? box.scrollWidth > box.clientWidth + 1 : table.getBoundingClientRect().right > viewport + 1;
    });
    return {
        page: document.documentElement.scrollWidth > viewport + 1,
        tables: wideTables.length,
    };
})()
JS;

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

        $overflows = [];

        $this->browse(function (Browser $browser) use ($pages, $state, &$overflows) {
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

                    if ($width !== 'phone') {
                        continue;
                    }

                    $found = $browser->script(self::OVERFLOW_SCRIPT)[0];

                    if ($found['page'] || $found['tables'] > 0) {
                        $overflows[] = sprintf(
                            '%s (page wider than the window: %s, tables wider than their box: %d)',
                            $entry['page'],
                            $found['page'] ? 'yes' : 'no',
                            $found['tables'],
                        );
                    }
                }
            }
        });

        foreach ($expected as $path) {
            $this->assertFileExists($path);
        }

        $this->assertSame(
            [],
            $overflows,
            'At phone width (390 px) these pages do not fit: '.implode('; ', $overflows),
        );
    }
}
