<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The period picker's popover must fit a phone: at 390 px its right edge stays inside the
 * window, so no quick pick or calendar day is cut off.
 */
class DateRangePickerPhoneTest extends DuskTestCase
{
    public function test_the_period_picker_popover_fits_a_phone_window(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(390, 844)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/finance')
                ->waitFor('button[aria-label="Escolher período"]')
                ->click('button[aria-label="Escolher período"]')
                ->waitFor('[data-radix-popper-content-wrapper]')
                // The popover fades in, so wait for it to settle before measuring.
                ->pause(500)
                ->assertSee('Trimestre passado');

            $box = $browser->script(<<<'JS'
const content = document.querySelector('[data-radix-popper-content-wrapper] > *').getBoundingClientRect();
return { left: content.left, right: content.right, viewport: document.documentElement.clientWidth };
JS)[0];

            $this->assertGreaterThanOrEqual(0, $box['left'], 'The period picker popover starts left of the window.');
            $this->assertLessThanOrEqual($box['viewport'], $box['right'], 'The period picker popover runs past the right edge of the window.');
        });
    }
}
