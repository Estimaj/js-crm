<?php

namespace Tests\Browser;

use App\Models\Appointment;
use App\Models\TimeBlock;
use Illuminate\Support\Carbon;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * On a phone the Agenda's Dia view fits the window: the time column and the whole day column
 * show with no sideways scroll in the card or the page. Semana still scrolls sideways inside
 * its card, and switching back to Dia shows the day from its left edge.
 */
class AppointmentsDayPhoneTest extends DuskTestCase
{
    /** The card's and the page's horizontal overflow, in pixels (zero or less means none). */
    private const MEASURE = <<<'JS'
const card = document.querySelector('[data-testid="appointments-grid"]');
const root = document.documentElement;
const grid = card.firstElementChild.getBoundingClientRect();
return {
    card: card.scrollWidth - card.clientWidth,
    page: root.scrollWidth - root.clientWidth,
    scrollLeft: card.scrollLeft,
    gridLeft: grid.left - card.getBoundingClientRect().left,
    gridRight: grid.right,
    viewport: root.clientWidth,
};
JS;

    private function signIn(Browser $browser): Browser
    {
        return $browser->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15);
    }

    /** Scrolls the element to the middle of the window. A click scrolls it only just into view, which can leave it under the sticky header. */
    private function centre(Browser $browser, string $selector): Browser
    {
        $browser->script('document.querySelector('.json_encode($selector).").scrollIntoView({ block: 'center' })");

        return $browser;
    }

    public function test_day_view_fits_a_phone_and_week_view_still_scrolls_sideways(): void
    {
        $day = Carbon::today();
        $start = $day->copy()->setTime(9, 0);
        $this->appointmentKept(Appointment::factory()->create([
            'client_id' => $this->clientCreated(['name' => 'Cliente com um nome muito muito comprido para caber na coluna do dia'])->id,
            'user_id' => $this->signedInStaff()->id,
            'service_id' => $this->serviceCreated()->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
        ]));
        $block = TimeBlock::factory()->create([
            'user_id' => $this->signedInStaff()->id,
            'starts_at' => $day->copy()->setTime(14, 0),
            'ends_at' => $day->copy()->setTime(16, 0),
            'reason' => 'Um motivo de bloqueio muito comprido que não cabe numa linha só no telemóvel',
        ]);

        try {
            $this->browse(function (Browser $browser) use ($day) {
                $this->signIn($browser->resize(390, 844))
                    // No view in the URL: the Agenda opens on Semana.
                    ->visit('/appointments')
                    ->waitFor('[data-testid="appointments-grid"]')
                    ->assertSeeIn('[role="group"][aria-label="Vista"] button[aria-pressed="true"]', 'Semana');

                $week = $browser->script(self::MEASURE)[0];
                $this->assertGreaterThan(0, $week['card'], 'Semana should scroll sideways inside its card on a phone.');
                $this->assertLessThanOrEqual(0, $week['page'], 'Semana should not scroll the page sideways.');

                // Scroll Semana sideways, then switch to Dia: the day shows from its left edge.
                $browser->script("document.querySelector('[data-testid=\"appointments-grid\"]').scrollLeft = 200");
                $browser->click('[role="group"][aria-label="Vista"] button:first-child')
                    ->waitFor('[role="group"][aria-label="Vista"] button[aria-pressed="true"]')
                    ->waitUntil("new URL(window.location.href).searchParams.get('view') === 'day'")
                    ->waitFor('button[aria-label^="Marcar"]');

                $dayView = $browser->script(self::MEASURE)[0];
                $this->assertLessThanOrEqual(0, $dayView['card'], 'Dia scrolls sideways inside its card on a phone.');
                $this->assertLessThanOrEqual(0, $dayView['page'], 'Dia scrolls the page sideways on a phone.');
                $this->assertEquals(0, $dayView['scrollLeft'], 'Dia does not start at the left edge of its card.');
                $this->assertGreaterThanOrEqual(0, $dayView['gridLeft'], 'Dia is cut off on the left.');
                $this->assertLessThanOrEqual($dayView['viewport'], $dayView['gridRight'], 'Dia is cut off on the right.');

                // Long text is cut off inside its box instead of widening the day column.
                $overflowing = $browser->script(<<<'JS'
return [...document.querySelectorAll('[data-testid="appointments-grid"] button.absolute')]
    .filter((button) => button.getBoundingClientRect().right > document.documentElement.clientWidth + 1).length;
JS)[0];
                $this->assertSame(0, $overflowing, 'An Appointment or a Time block runs past the window.');

                // Tapping an empty slot opens the booking dialog for that day and time.
                $browser->click('button[aria-label$="às 20:00"]')
                    ->waitFor('#start_time')
                    ->pause(300)
                    ->assertInputValue('#date', $day->toDateString())
                    ->assertInputValue('#start_time', '20:00')
                    ->keys('[role="dialog"]', '{escape}')
                    ->waitUntilMissing('#start_time');

                // Tapping an Appointment opens it.
                $this->centre($browser, 'button.absolute.rounded-\\[4px\\]')
                    ->click('button.absolute.rounded-\\[4px\\]')
                    ->waitFor('#service')
                    ->pause(300)
                    ->keys('[role="dialog"]', '{escape}')
                    ->waitUntilMissing('#service');

                // Tapping a Time block opens it.
                $this->centre($browser, 'button[aria-label^="Bloqueio de horário"]')
                    ->click('button[aria-label^="Bloqueio de horário"]')
                    ->waitFor('[role="dialog"]')
                    ->pause(300)
                    ->keys('[role="dialog"]', '{escape}')
                    ->waitUntilMissing('[role="dialog"]');

                // Back to Semana: it scrolls sideways inside its card again, with the page still.
                // Semana has seven day headers and seven day columns, Dia one of each, so wait for more than seven cells.
                $this->centre($browser, '[role="group"][aria-label="Vista"] button:last-child')
                    ->click('[role="group"][aria-label="Vista"] button:last-child')
                    ->waitUntil("new URL(window.location.href).searchParams.get('view') === 'week'")
                    ->waitUntil("document.querySelectorAll('[data-testid=\"appointments-grid\"] > div > div.border-l').length > 7");

                $backToWeek = $browser->script(self::MEASURE)[0];
                $this->assertGreaterThan(0, $backToWeek['card'], 'Semana stopped scrolling sideways after switching back from Dia.');
                $this->assertLessThanOrEqual(0, $backToWeek['page'], 'Semana scrolls the page sideways.');
            });
        } finally {
            $block->delete();
        }
    }

    public function test_day_and_week_views_do_not_scroll_sideways_on_desktop(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signIn($browser->resize(1280, 800))
                ->visit('/appointments?view=week')
                ->waitFor('[data-testid="appointments-grid"]');

            $week = $browser->script(self::MEASURE)[0];
            $this->assertLessThanOrEqual(0, $week['card'], 'Semana scrolls sideways on desktop.');
            $this->assertLessThanOrEqual(0, $week['page'], 'Semana scrolls the page sideways on desktop.');

            $browser->visit('/appointments?view=day')->waitFor('[data-testid="appointments-grid"]');

            $day = $browser->script(self::MEASURE)[0];
            $this->assertLessThanOrEqual(0, $day['card'], 'Dia scrolls sideways on desktop.');
            $this->assertLessThanOrEqual(0, $day['page'], 'Dia scrolls the page sideways on desktop.');
        });
    }
}
