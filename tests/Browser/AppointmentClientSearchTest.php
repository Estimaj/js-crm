<?php

namespace Tests\Browser;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a Client in the Appointment dialog's Cliente field by typing part of the
 * name: the list narrows to the match, ignoring accents, and Enter picks it, which
 * shows that Client in the field.
 */
class AppointmentClientSearchTest extends DuskTestCase
{
    public function test_typing_part_of_a_client_name_and_pressing_enter_picks_that_client(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        // The name has an accent and the search does not: "João" is found by "joao".
        $client = $this->clientCreated(['name' => 'João '.$token, 'phone' => '912 345 678']);

        $this->browse(function (Browser $browser) use ($client, $token) {
            $this->openClientList($browser)
                // Nothing is typed and no Client is chosen, so the list opens with no row highlighted: Enter picks nothing.
                ->keys('input[cmdk-input]', '{enter}')
                ->pause(300)
                ->assertPresent('input[cmdk-input]')
                ->assertMissing('#new_client_name')
                // The search highlights the match before Enter is sent. Were "+ Novo cliente" highlighted instead, Enter would open
                // the new-Client fields, which the last assertion rules out.
                ->type('input[cmdk-input]', 'joao '.$token)
                ->waitFor('//div[@cmdk-item][@aria-selected="true"][contains(., "'.$client->name.'")]')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', $client->name)
                ->assertMissing('#new_client_name');
        });
    }

    /** Signs in, opens a new Appointment and opens its Cliente list, waiting until the search input is there. */
    private function openClientList(Browser $browser): Browser
    {
        return $browser->resize(1280, 800)
            ->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15)
            ->visit('/appointments?view=day&date='.Carbon::today()->toDateString())
            ->click('//button[contains(., "Nova marcação")]')
            ->waitFor('#client')
            ->click('#client')
            ->waitFor('input[cmdk-input]');
    }
}
