<?php

namespace Tests\Browser;

use App\Enums\AppointmentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * In the edit dialog of an existing Appointment, the Client's name in the title and
 * "Ver ficha do cliente" under it are one link that opens the Client's history. The
 * bottom-left slot of the dialog holds only "+ Adicionar serviço".
 */
class AppointmentOpenClientHistoryTest extends DuskTestCase
{
    public function test_the_client_name_and_the_label_under_it_open_the_client_history(): void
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
                ->waitFor('[role="dialog"] a[href="/clients/'.$appointment->client_id.'"]')
                // The dialog animates in, and a click while it is still moving can miss.
                ->pause(300)
                ->assertSeeIn('[role="dialog"] h2', $client)
                ->assertSeeIn('[role="dialog"] a[href="/clients/'.$appointment->client_id.'"]', 'Ver ficha do cliente');

            // The bottom-left slot of the footer holds only "+ Adicionar serviço".
            $this->assertTrue($browser->script(
                "const slot = document.querySelector('button[form=\"appointment-form\"]').parentElement.parentElement.firstElementChild;"
                ."return slot.childElementCount === 1 && slot.firstElementChild.textContent.trim() === '+ Adicionar serviço';"
            )[0]);

            // The name and the label sit in the same link, with the label under the name and no underline while the pointer is on it.
            $browser->mouseover('[role="dialog"] h2');
            $this->assertTrue($browser->script(
                "const link = document.querySelector('[role=\"dialog\"] a[href=\"/clients/".$appointment->client_id."\"]');"
                ."const title = link.querySelector('h2');"
                ."const hint = [...link.querySelectorAll('span')].find((el) => el.textContent.trim() === 'Ver ficha do cliente');"
                .'return !!title && !!hint && hint.getBoundingClientRect().top >= title.getBoundingClientRect().bottom'
                ." && getComputedStyle(title).textDecorationLine === 'none' && getComputedStyle(hint).textDecorationLine === 'none';"
            )[0]);

            $browser->click('[role="dialog"] h2')
                ->waitUntil("window.location.pathname === '/clients/".$appointment->client_id."'", 15)
                ->assertPathIs('/clients/'.$appointment->client_id)
                ->assertSee($client);
        });
    }
}
