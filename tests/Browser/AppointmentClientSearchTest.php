<?php

namespace Tests\Browser;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a Client in the Appointment dialog's Cliente field by typing part of the
 * name: the list narrows to the match, ignoring accents, and picking it, by a click
 * or by Enter, shows that Client in the field.
 */
class AppointmentClientSearchTest extends DuskTestCase
{
    public function test_typing_part_of_a_client_name_finds_and_picks_that_client(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        // The name has an accent and the search does not: "João" is found by "joao".
        $client = $this->clientCreated(['name' => 'João '.$token, 'phone' => '912 345 678']);

        $this->browse(function (Browser $browser) use ($client, $token) {
            $this->searchForClient($browser, 'joao '.$token, $client->name)
                ->click('//div[@cmdk-item][contains(., "'.$client->name.'")]')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', $client->name);
        });
    }

    public function test_enter_picks_the_client_the_search_found(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        $client = $this->clientCreated(['name' => 'João '.$token, 'phone' => '912 345 678']);

        $this->browse(function (Browser $browser) use ($client, $token) {
            // The match is highlighted before the keys are sent. ArrowDown must not reach "+ Novo cliente":
            // Enter would then pick it and create a duplicate Client.
            $this->searchForClient($browser, 'joao '.$token, $client->name)
                ->waitFor('//div[@cmdk-item][@aria-selected="true"][contains(., "'.$client->name.'")]')
                ->keys('input[cmdk-input]', '{arrow_down}', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', $client->name)
                ->assertMissing('#new_client_name');
        });
    }

    /** Signs in, opens a new Appointment and types the search into the Cliente field, waiting until the Client is listed. */
    private function searchForClient(Browser $browser, string $search, string $clientName): Browser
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
            ->waitFor('input[cmdk-input]')
            ->type('input[cmdk-input]', $search)
            ->waitFor('//div[@cmdk-item][contains(., "'.$clientName.'")]');
    }
}
