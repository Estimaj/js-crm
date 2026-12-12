<?php

namespace Tests\Browser;

use App\Enums\AppointmentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Picking a Service in the edit form of an existing Appointment, through the Serviço
 * combobox, fills in that Service's current price and duration, the Service the
 * Appointment already has included. The colour formula is left as it was.
 */
class AppointmentServicePickTest extends DuskTestCase
{
    public function test_picking_a_service_in_the_edit_form_fills_in_its_price_and_duration(): void
    {
        $stored = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 45, 'price' => 25_500]);
        $picked = $this->serviceCreated(['name' => 'Coloração Dusk '.Str::random(6), 'duration_minutes' => 90, 'price' => 40_500, 'uses_colour_formula' => true]);

        // The Appointment keeps the factory's price (30,00) and duration (60 minutes), which differ from both Services.
        $appointment = $this->appointmentOn(Carbon::today(), AppointmentStatus::Pending, null, $stored);
        $client = 'Cliente Dusk '.Str::random(6);
        $appointment->client->update(['name' => $client]);
        $appointment->update(['colour_formula' => 'Fórmula de teste']);

        $this->browse(function (Browser $browser) use ($stored, $picked, $client) {
            $browser->resize(1280, 800)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/appointments?view=day&date='.Carbon::today()->toDateString())
                ->click('//button[contains(., "'.$client.'")]')
                ->waitFor('#service')
                // The dialog animates in, and a click on the field while it is still moving can miss the field.
                ->pause(300)
                ->assertInputValue('#duration_minutes', '60')
                ->assertInputValue('#price', '30,00');

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '90'")
                ->assertInputValue('#price', '40,50')
                ->assertInputValue('#colour_formula', 'Fórmula de teste');

            $this->pickService($browser, $stored->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '45'")
                ->assertInputValue('#price', '25,50')
                ->assertInputValue('#colour_formula', 'Fórmula de teste')
                ->clear('#duration_minutes')
                ->type('#duration_minutes', '75')
                ->assertInputValue('#duration_minutes', '75')
                ->clear('#price')
                ->type('#price', '55,00')
                ->assertInputValue('#price', '55,00');
        });

        // Picking fills the form only: nothing is saved until the form is.
        $appointment->refresh();
        $this->assertSame(60, $appointment->duration_minutes);
        $this->assertSame(30_000, $appointment->price);
    }

    /** Opens the Serviço list, searches for the Service by its name and picks the row the search rests on. */
    private function pickService(Browser $browser, string $name): void
    {
        $browser->click('#service')
            ->waitFor('input[cmdk-input]')
            ->type('input[cmdk-input]', $name)
            ->waitForTextIn('[cmdk-item][aria-selected="true"]', $name)
            ->keys('input[cmdk-input]', '{enter}')
            ->waitUntilMissing('input[cmdk-input]')
            ->assertSeeIn('#service', $name);
    }
}
