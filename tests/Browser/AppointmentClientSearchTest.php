<?php

namespace Tests\Browser;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a Client in the Appointment dialog's Cliente field by typing part of the
 * name: the list narrows to the match, ignoring accents, and Enter picks it, which
 * shows that Client in the field. When nothing matches, "+ Novo cliente" is the row
 * Enter picks, and it opens the new-Client fields filled in from the search: the name,
 * or the phone when the search is only digits.
 */
class AppointmentClientSearchTest extends DuskTestCase
{
    // The row of the Cliente list the highlight rests on. Dusk's waitForTextIn takes CSS, not XPath, so the row is found by its cmdk attributes.
    private const HIGHLIGHTED_ROW = '[cmdk-item][aria-selected="true"]';

    public function test_the_client_search_picks_a_client_and_prefills_a_new_client_through_novo_cliente(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        // The name has an accent and the search does not: "João" is found by "joao".
        $client = $this->clientCreated(['name' => 'João '.$token, 'phone' => '912 345 678']);
        $newName = 'Nova '.$token;
        // Nine digits that no Client's phone holds, so a search of them matches no Client.
        $digits = '9'.random_int(10000000, 99999999);

        $this->browse(function (Browser $browser) use ($client, $token, $newName, $digits) {
            $this->openClientList($browser)
                // Nothing is typed and no Client is chosen, so the list opens with no row highlighted: Enter picks nothing.
                ->keys('input[cmdk-input]', '{enter}')
                ->pause(300)
                ->assertPresent('input[cmdk-input]')
                ->assertMissing('#new_client_name')
                // The search highlights the match before Enter is sent. Were "+ Novo cliente" highlighted instead, Enter would open
                // the new-Client fields, which the last assertion rules out.
                ->type('input[cmdk-input]', 'joao '.$token)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, $client->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', $client->name)
                ->assertMissing('#new_client_name')
                // No Client is called $newName, so no row offers to create one: "+ Novo cliente" is the row the search rests on, and
                // Enter on it opens the new-Client fields with the search text as the name and the phone left empty.
                ->click('#client')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $newName)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->assertDontSeeIn('[cmdk-list]', 'Criar cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitFor('#new_client_name')
                ->assertInputValue('#new_client_name', $newName)
                ->assertPresent('#new_client_phone')
                ->assertInputValue('#new_client_phone', '')
                // "+ Novo cliente" is already the chosen row, so picking it again changes nothing: the name Staff typed is kept.
                ->click('#client')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', 'Outra')
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertInputValue('#new_client_name', $newName)
                // Picking the Client again clears the new-Client fields. A search made only of digits, then "+ Novo cliente" newly
                // chosen, fills Telefone with it and leaves Nome blank.
                ->click('#client')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', 'joao '.$token)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, $client->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertMissing('#new_client_name')
                ->click('#client')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $digits)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitFor('#new_client_phone')
                ->assertInputValue('#new_client_phone', $digits)
                ->assertInputValue('#new_client_name', '');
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
            ->waitForText('Nova marcação')
            ->clickAtXPath('//button[contains(., "Nova marcação")]')
            ->waitFor('#client')
            // The dialog animates in, and a click on the field while it is still moving can miss the field.
            ->pause(300)
            ->click('#client')
            ->waitFor('input[cmdk-input]');
    }
}
