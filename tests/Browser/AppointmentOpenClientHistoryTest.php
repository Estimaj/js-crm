<?php

namespace Tests\Browser;

use App\Enums\AppointmentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * In the edit dialog of an existing Appointment, "Abrir ficha" is a small arrow icon
 * after the Client's name in the title. It is named "Abrir ficha" for screen readers
 * and in its tooltip, and it opens the Client's history. The bottom-left slot of the
 * dialog holds only "+ Adicionar serviço".
 */
class AppointmentOpenClientHistoryTest extends DuskTestCase
{
    public function test_the_arrow_after_the_client_name_opens_the_client_history(): void
    {
        $appointment = $this->appointmentOn(Carbon::today(), AppointmentStatus::Pending);
        $client = 'Cliente Dusk '.Str::random(6);
        $appointment->client->update(['name' => $client]);

        $this->browse(function (Browser $browser) use ($appointment, $client) {
            $browser->resize(1280, 800)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/appointments?view=day&date='.Carbon::today()->toDateString())
                ->click('//button[contains(., "'.$client.'")]')
                ->waitFor('[role="dialog"] a[aria-label="Abrir ficha"]')
                // The dialog animates in, and a click while it is still moving can miss.
                ->pause(300)
                ->assertSeeIn('[role="dialog"] h2', $client)
                ->assertDontSee('Abrir ficha →');

            // The bottom-left slot of the footer holds only "+ Adicionar serviço".
            $this->assertTrue($browser->script(
                "const slot = document.querySelector('button[form=\"appointment-form\"]').parentElement.parentElement.firstElementChild;"
                ."return slot.childElementCount === 1 && slot.firstElementChild.textContent.trim() === '+ Adicionar serviço';"
            )[0]);

            // The icon follows the name in the title block.
            $this->assertTrue($browser->script(
                "const link = document.querySelector('[role=\"dialog\"] a[aria-label=\"Abrir ficha\"]');"
                ."const title = document.querySelector('[role=\"dialog\"] h2');"
                .'return link.parentElement === title.parentElement && !!(title.compareDocumentPosition(link) & Node.DOCUMENT_POSITION_FOLLOWING);'
            )[0]);

            // The tooltip opens on hover, with the same name.
            $browser->mouseover('[role="dialog"] a[aria-label="Abrir ficha"]')
                ->waitFor('[role="tooltip"]')
                ->assertSeeIn('[role="tooltip"]', 'Abrir ficha');

            $browser->click('[role="dialog"] a[aria-label="Abrir ficha"]')
                ->waitUntil("window.location.pathname === '/clients/".$appointment->client_id."'", 15)
                ->assertPathIs('/clients/'.$appointment->client_id)
                ->assertSee($client);
        });
    }
}
