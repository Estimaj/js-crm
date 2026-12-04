<?php

namespace Tests\Browser;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a Client in the booking dialog's Cliente field by typing part of the
 * name: the list narrows to the match, ignoring accents, and picking it shows
 * that Client in the field.
 */
class AppointmentClientSearchTest extends DuskTestCase
{
    public function test_typing_part_of_a_client_name_finds_and_picks_that_client(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        // The name has an accent and the search does not: "João" is found by "joao".
        $client = $this->clientCreated(['name' => 'João '.$token, 'phone' => '912 345 678']);

        $this->browse(function (Browser $browser) use ($client, $token) {
            $browser->resize(1280, 800)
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
                ->type('input[cmdk-input]', 'joao '.$token)
                ->waitFor('//div[@cmdk-item][contains(., "'.$client->name.'")]')
                ->click('//div[@cmdk-item][contains(., "'.$client->name.'")]')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', $client->name);
        });
    }
}
