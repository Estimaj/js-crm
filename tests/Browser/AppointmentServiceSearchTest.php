<?php

namespace Tests\Browser;

use App\Models\Appointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a Service in the Appointment dialog's Serviço field. Each Service reads
 * "Category · Service" in the list and on the closed field, and the search matches that
 * text: by the Service name, by the category name, in any order. When nothing matches the
 * list says so, and an empty Serviço blocks the save through the browser's own check.
 */
class AppointmentServiceSearchTest extends DuskTestCase
{
    public function test_the_service_search_finds_by_name_and_by_category_and_labels_the_choice(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        $hair = $this->serviceCategoryCreated(['name' => 'Cabelo '.$token]);
        $beard = $this->serviceCategoryCreated(['name' => 'Barba '.$token]);
        $trim = $this->serviceCreated(['name' => 'Aparar '.$token, 'service_category_id' => $hair->id]);
        $dye = $this->serviceCreated(['name' => 'Tingir '.$token, 'service_category_id' => $beard->id]);
        $trimLabel = $hair->name.' · '.$trim->name;
        $dyeLabel = $beard->name.' · '.$dye->name;

        $this->browse(function (Browser $browser) use ($token, $trim, $trimLabel, $dyeLabel) {
            $this->openServiceList($browser)
                // Both Services are listed, each as "Category · Service".
                ->type('input[cmdk-input]', $token)
                ->waitForTextIn('[cmdk-list]', $trimLabel)
                ->assertSeeIn('[cmdk-list]', $dyeLabel)
                ->assertScript("document.querySelectorAll('[cmdk-item]').length", 2)
                // The Service name finds its Service only.
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', $trim->name)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $trimLabel)
                // The category name finds the Services of that category only, whatever the case and the order of the words.
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', strtoupper('barba '.$token))
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $dyeLabel)
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', $token.' tingir')
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $dyeLabel)
                // Nothing matches.
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'zzz'.$token)
                ->waitForText('Nenhum serviço encontrado.')
                ->assertScript("document.querySelectorAll('[cmdk-item]').length", 0)
                // The row found is picked with Enter, and the closed field shows the label.
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'barba '.$token)
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', $dyeLabel)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#service', $dyeLabel);
        });
    }

    public function test_an_empty_servico_blocks_the_save(): void
    {
        $client = $this->clientCreated(['name' => 'Cliente Dusk '.Str::random(6)]);

        $this->browse(function (Browser $browser) use ($client) {
            $this->openServiceList($browser)
                // Close the list without picking: Escape leaves the Serviço empty.
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#service', 'Pesquisar serviço…')
                // Pick the Client, so that the Serviço is the only field left empty.
                ->click('#client')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $client->name)
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', $client->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->press('Guardar')
                ->pause(500)
                // The dialog is still open and the browser flags the Serviço field, which is the one invalid input.
                ->assertPresent('#service')
                ->assertScript("document.querySelectorAll('#appointment-form input:invalid').length", 1)
                ->assertScript("document.querySelector('#service').parentElement.querySelector('input:invalid') !== null", true);
        });

        $this->assertFalse(Appointment::query()->where('client_id', $client->id)->exists());
    }

    /** Signs in, opens a new Appointment and opens its Serviço list, waiting until the search input is there. */
    private function openServiceList(Browser $browser): Browser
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
            ->waitFor('#service')
            // The dialog animates in, and a click on the field while it is still moving can miss the field.
            ->pause(300)
            ->click('#service')
            ->waitFor('input[cmdk-input]');
    }
}
