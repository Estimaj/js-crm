<?php

namespace Tests\Browser;

use App\Models\Appointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * "+ Adicionar serviço" in the new-Appointment dialog saves the Appointment and keeps the
 * dialog open for the next one: the same Client, starting when the saved one ends, with
 * the Service, duration and price cleared. "Guardar" on the next one saves it and closes
 * the dialog.
 */
class AppointmentChainTest extends DuskTestCase
{
    public function test_adicionar_servico_books_the_next_service_for_the_same_client_when_the_previous_one_ends(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        // A day with no Appointments of the testing login, so the 09:00 the dialog opens at is free.
        $day = Carbon::today()->addDays(5);
        $client = $this->clientCreated(['name' => 'Cliente Chain '.$token]);
        $first = $this->serviceCreated(['name' => 'Corte Chain '.$token, 'duration_minutes' => 60, 'price' => 25_500]);
        $second = $this->serviceCreated(['name' => 'Escova Chain '.$token, 'duration_minutes' => 30, 'price' => 12_000]);

        $this->browse(function (Browser $browser) use ($client, $day, $first, $second) {
            // Opening the day with the Client in the URL opens "Nova marcação" for that Client, at 09:00.
            $browser->resize(1280, 800)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/appointments?view=day&date='.$day->toDateString().'&client='.$client->id)
                ->waitFor('#service')
                // The dialog animates in, and a click on the field while it is still moving can miss the field.
                ->pause(300)
                ->assertSeeIn('#client', $client->name)
                ->assertInputValue('#start_time', '09:00');

            $this->pickService($browser, $first->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '60'")
                ->click('//button[contains(., "Adicionar serviço")]')
                // The saved Appointment ends at 10:00, so the form now starts the next one then.
                ->waitUntil("document.getElementById('start_time').value === '10:00'")
                ->assertInputValue('#date', $day->toDateString())
                ->assertSeeIn('#client', $client->name)
                ->assertDontSeeIn('#service', $first->name)
                ->assertInputValue('#duration_minutes', '')
                ->assertInputValue('#price', '');

            $this->pickService($browser, $second->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '30'")
                ->click('//button[normalize-space()="Guardar"]')
                // "Guardar" on the last Appointment closes the dialog.
                ->waitUntilMissing('#service');
        });

        $appointments = Appointment::where('client_id', $client->id)->orderBy('starts_at')->get();

        // Track what the browser saved, so the test removes it.
        foreach ($appointments as $appointment) {
            $this->trackAppointment($appointment);
        }

        $this->assertCount(2, $appointments);
        $this->assertSame($first->id, $appointments[0]->service_id);
        $this->assertSame($second->id, $appointments[1]->service_id);
        $this->assertSame('09:00', $appointments[0]->starts_at->format('H:i'));
        $this->assertSame('10:00', $appointments[1]->starts_at->format('H:i'));
        $this->assertTrue($appointments[1]->starts_at->eq($appointments[0]->ends_at));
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
