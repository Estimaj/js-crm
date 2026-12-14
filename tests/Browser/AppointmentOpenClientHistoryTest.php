<?php

namespace Tests\Browser;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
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
    public function test_the_name_and_the_label_under_it_are_one_link_with_no_underline_and_the_footer_holds_only_add_service(): void
    {
        [$appointment, $client] = $this->pendingAppointmentOfANewClient();
        $link = $this->clientLink($appointment);

        $this->browse(function (Browser $browser) use ($appointment, $client, $link) {
            $this->openEditDialog($browser, $appointment, $client)
                ->assertSeeIn('[role="dialog"] h2', $client)
                ->assertSeeIn($link, 'Ver ficha do cliente');

            // The bottom-left slot of the footer holds only "+ Adicionar serviço".
            $this->assertTrue($browser->script(
                "const slot = document.querySelector('button[form=\"appointment-form\"]').parentElement.parentElement.firstElementChild;"
                ."return slot.childElementCount === 1 && slot.firstElementChild.textContent.trim() === '+ Adicionar serviço';"
            )[0]);

            // The name and the label are inside the same link, with the label under the name.
            $this->assertTrue($browser->script(
                "const link = document.querySelector('".$link."');"
                ."const title = link.querySelector('h2');"
                ."const hint = link.querySelector(':scope > span');"
                .'return !!title && !!hint && hint.textContent.trim() === \'Ver ficha do cliente\''
                .' && hint.getBoundingClientRect().top >= title.getBoundingClientRect().bottom;'
            )[0]);

            // No underline with the pointer on the name or on the label. text-decoration is not inherited,
            // so the link itself is read as well: an underline set on it would not show on the heading or the label.
            foreach (['[role="dialog"] h2', $link.' > span'] as $target) {
                $browser->mouseover($target);

                $this->assertTrue($browser->script(
                    "const link = document.querySelector('".$link."');"
                    ."return [link, link.querySelector('h2'), link.querySelector(':scope > span')]"
                    .".every((el) => getComputedStyle(el).textDecorationLine === 'none');"
                )[0], "There is an underline with the pointer on {$target}.");
            }
        });
    }

    public function test_clicking_the_client_name_opens_the_client_history(): void
    {
        [$appointment, $client] = $this->pendingAppointmentOfANewClient();

        $this->browse(function (Browser $browser) use ($appointment, $client) {
            $this->openEditDialog($browser, $appointment, $client)
                ->click('[role="dialog"] h2');

            $this->assertOnTheClientHistory($browser, $appointment, $client);
        });
    }

    public function test_clicking_ver_ficha_do_cliente_opens_the_client_history(): void
    {
        [$appointment, $client] = $this->pendingAppointmentOfANewClient();

        $this->browse(function (Browser $browser) use ($appointment, $client) {
            $this->openEditDialog($browser, $appointment, $client)
                ->click($this->clientLink($appointment).' > span');

            $this->assertOnTheClientHistory($browser, $appointment, $client);
        });
    }

    /**
     * @return array{0: Appointment, 1: string}
     */
    private function pendingAppointmentOfANewClient(): array
    {
        $appointment = $this->appointmentOn(Carbon::today(), AppointmentStatus::Pending);
        $client = 'Cliente Dusk '.Str::random(6);
        $appointment->client->update(['name' => $client]);

        return [$appointment, $client];
    }

    private function clientLink(Appointment $appointment): string
    {
        return '[role="dialog"] a[href="/clients/'.$appointment->client_id.'"]';
    }

    private function openEditDialog(Browser $browser, Appointment $appointment, string $client): Browser
    {
        return $browser->resize(1280, 800)
            ->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15)
            ->visit('/appointments?view=day&date='.Carbon::today()->toDateString())
            ->click('//button[contains(., "'.$client.'")]')
            ->waitFor($this->clientLink($appointment))
            // The dialog animates in, and a click while it is still moving can miss.
            ->pause(300);
    }

    private function assertOnTheClientHistory(Browser $browser, Appointment $appointment, string $client): void
    {
        $browser->waitUntil("window.location.pathname === '/clients/".$appointment->client_id."'", 15)
            ->assertPathIs('/clients/'.$appointment->client_id)
            ->assertSee($client);
    }
}
