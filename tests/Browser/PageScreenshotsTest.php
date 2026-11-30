<?php

namespace Tests\Browser;

use InvalidArgumentException;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Throwable;

/**
 * Screenshots every page in plan.json (in the runner's state folder) at
 * desktop and phone width, signed in with the testing login that seeding
 * creates in local and testing. A page's steps run after the visit and before
 * the screenshot, so a dialog that only an interaction opens is captured too.
 * The steps run once, at desktop width; the phone screenshot is the same state
 * after a resize.
 * Images go to the state folder only.
 */
class PageScreenshotsTest extends DuskTestCase
{
    private const WIDTHS = [
        'desktop' => [1280, 800],
        'phone' => [390, 844],
    ];

    /**
     * Seconds a waitForText step waits before it fails.
     */
    private const WAIT_SECONDS = 10;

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

        $pages = $plan->pagesFor($state);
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

        /** @var list<string> $failures */
        $failures = [];

        $this->browse(function (Browser $browser) use ($pages, $state, &$failures) {
            $browser->resize(...self::WIDTHS['desktop'])
                ->visit('/login')
                ->waitFor('form')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15);

            foreach ($pages as $entry) {
                // A page without steps is visited at each width. A page with steps runs them
                // once, at the first width, and the other widths resize that same state: a
                // step that saves would otherwise save again, or find its row already changed.
                $visited = false;

                foreach (self::WIDTHS as $width => [$w, $h]) {
                    $name = PagePlan::screenshotName($state, $entry['page'], $width);
                    $browser->resize($w, $h);

                    if ($entry['steps'] !== [] && $visited) {
                        $browser->pause(500)->screenshot($name);

                        continue;
                    }

                    $browser->visit($entry['path'])->pause(500);
                    $visited = true;

                    // A step that fails still leaves a screenshot of where it stopped, and the
                    // other pages still run. The test fails at the end and names each failure.
                    try {
                        foreach ($entry['steps'] as $s => $step) {
                            $this->runStep($browser, $step);
                            $browser->pause(300);
                        }
                    } catch (Throwable $e) {
                        $failures[] = "{$entry['page']} at {$width}, step ".($s + 1)." ({$step['action']} \"{$step['target']}\"): ".strtok($e->getMessage(), "\n");
                    }

                    $browser->screenshot($name);
                }
            }
        });

        foreach ($expected as $path) {
            $this->assertFileExists($path);
        }

        $this->assertSame([], $failures, "Some steps failed. Each screenshot shows where its page stopped:\n- ".implode("\n- ", $failures));
    }

    /**
     * @param  array{action: string, target: string, value: ?string}  $step
     */
    private function runStep(Browser $browser, array $step): void
    {
        match ($step['action']) {
            'press' => $browser->press($step['target']),
            'click' => $browser->click($step['target']),
            'type' => $browser->type($step['target'], (string) $step['value']),
            'select' => $browser->select($step['target'], (string) $step['value']),
            'waitForText' => $browser->waitForText($step['target'], self::WAIT_SECONDS),
            default => throw new InvalidArgumentException("Unknown step action: {$step['action']}."),
        };
    }
}
