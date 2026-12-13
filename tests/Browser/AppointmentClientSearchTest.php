<?php

namespace Tests\Browser;

use App\Models\Client;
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

    public function test_the_client_search_picks_a_client_and_prefills_a_new_client_from_the_search(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        // The name has an accent and the search does not: "João" is found by "joao".
        $client = $this->clientCreated(['name' => 'João '.$token, 'phone' => '912 345 678']);
        $newName = 'Nova '.$token;
        // Nine digits that no Client's phone holds, so a search of them matches no Client. The search is typed spaced, as the phone is written.
        $digits = '9'.random_int(10000000, 99999999);
        $spaced = substr($digits, 0, 3).' '.substr($digits, 3, 3).' '.substr($digits, 6);

        $this->browse(function (Browser $browser) use ($client, $token, $newName, $spaced) {
            $browser = $this->openClientList($browser)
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
                ->assertMissing('#new_client_name');

            // No Client is called $newName, so "+ Novo cliente" is the only row the search offers, and the row the search rests on. Enter
            // on it opens the new-Client fields with the search text as the name and the phone left empty.
            $browser = $this->reopenClientList($browser)
                ->type('input[cmdk-input]', $newName)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->assertScript("document.querySelectorAll('[cmdk-item]').length", 1)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitFor('#new_client_name')
                ->assertInputValue('#new_client_name', $newName)
                ->assertPresent('#new_client_phone')
                ->assertInputValue('#new_client_phone', '');

            // "+ Novo cliente" is already the chosen row, so picking it again changes nothing: the name Staff typed is kept.
            $browser = $this->reopenClientList($browser)
                ->type('input[cmdk-input]', 'Outra')
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertInputValue('#new_client_name', $newName);

            // Picking the Client again clears the new-Client fields. A search made only of digits, then "+ Novo cliente" newly
            // chosen, fills Telefone with it and leaves Nome blank.
            $browser = $this->reopenClientList($browser)
                ->type('input[cmdk-input]', 'joao '.$token)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, $client->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertMissing('#new_client_name');

            $this->reopenClientList($browser)
                ->type('input[cmdk-input]', $spaced)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitFor('#new_client_phone')
                ->assertInputValue('#new_client_phone', $spaced)
                ->assertInputValue('#new_client_name', '');
        });
    }

    /**
     * Picking a Client, then "+ Novo cliente" with nothing typed, then reopening the list: the highlight must rest on "+ Novo cliente", the row
     * already chosen, not on the Client picked before it, or Enter would pick that Client again and lose the new-Client fields.
     */
    public function test_reopening_after_novo_cliente_keeps_it_highlighted_over_the_earlier_client(): void
    {
        $client = $this->clientCreated(['name' => 'Cliente '.strtolower(Str::random(6))]);

        $this->browse(function (Browser $browser) use ($client) {
            $browser = $this->openClientList($browser)
                ->type('input[cmdk-input]', $client->name)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, $client->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', $client->name);

            // Reopen and pick "+ Novo cliente" with nothing typed, as the search box opens empty.
            $browser = $this->reopenClientList($browser)
                ->clickAtXPath('//*[@cmdk-item][contains(., "+ Novo cliente")]')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitFor('#new_client_name');

            // Reopening again must highlight "+ Novo cliente" itself, not the Client picked earlier.
            $this->reopenClientList($browser)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', '+ Novo cliente')
                ->assertPresent('#new_client_name');
        });
    }

    /**
     * The same highlight bug the test above covers could in principle recur while the list stays open the whole time, since cmdk's own
     * CommandItems mount and unmount as the search narrows and widens, which can call back into the highlight logic more than once a
     * render. Narrowing the search to the earlier Client and clearing it again, without ever closing the list, must not leave the
     * highlight (or the pick Enter makes) on that Client.
     */
    public function test_retyping_while_novo_cliente_is_chosen_keeps_it_highlighted(): void
    {
        $client = $this->clientCreated(['name' => 'Cliente '.strtolower(Str::random(6))]);

        $this->browse(function (Browser $browser) use ($client) {
            $browser = $this->openClientList($browser)
                ->clickAtXPath('//*[@cmdk-item][contains(., "+ Novo cliente")]')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitFor('#new_client_name');

            // Backspace, not clear(): clear() sets the field's value without a real keystroke, so React's controlled input (which Dusk's
            // own type() backs out of first) never sees the change and the search stays what it was.
            $this->reopenClientList($browser)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->type('input[cmdk-input]', $client->name)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, $client->name)
                ->keys('input[cmdk-input]', ...array_fill(0, mb_strlen($client->name), '{backspace}'))
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#client', '+ Novo cliente')
                ->assertPresent('#new_client_name');
        });
    }

    /**
     * With no Client at all, "+ Novo cliente" opens chosen with blank fields, and a search still fills them. The test needs an empty database,
     * which a fresh stack from scripts/stack-up.sh has, so it is skipped when a Client exists rather than removing any.
     */
    public function test_the_empty_client_list_fills_a_new_client_from_the_search(): void
    {
        if (Client::query()->exists()) {
            $this->markTestSkipped('Needs an empty database: a fresh stack from scripts/stack-up.sh holds no Clients.');
        }

        $newName = 'Nova '.strtolower(Str::random(6));

        $this->browse(function (Browser $browser) use ($newName) {
            $this->openClientList($browser)
                // Nothing is typed and no Client exists, so "+ Novo cliente" is the chosen row and its fields are empty.
                ->assertInputValue('#new_client_name', '')
                ->assertInputValue('#new_client_phone', '')
                ->type('input[cmdk-input]', $newName)
                ->waitForTextIn(self::HIGHLIGHTED_ROW, '+ Novo cliente')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertInputValue('#new_client_name', $newName)
                ->assertInputValue('#new_client_phone', '');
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

    /** Reopens the Cliente list, which a prior pick already closed, waiting until the search input is there. */
    private function reopenClientList(Browser $browser): Browser
    {
        return $browser->click('#client')->waitFor('input[cmdk-input]');
    }
}
