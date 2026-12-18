<?php

namespace Tests\Browser;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Narrowing the Serviços e preços list. The category select offers "Todas" first and finds a category by
 * part of its name, the name box finds Services by part of their name, the two combine and both live in the
 * address, so a reload keeps them. With no match the page says so and "Limpar filtros" clears both.
 */
class ServiceFiltersTest extends DuskTestCase
{
    public function test_the_select_and_the_name_search_narrow_the_list(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        $hair = $this->serviceCategoryCreated(['name' => 'Cabelo '.$token]);
        $nails = $this->serviceCategoryCreated(['name' => 'Unhas '.$token]);
        $this->serviceCreated(['name' => 'Corte '.$token, 'service_category_id' => $hair->id]);
        $this->serviceCreated(['name' => 'Corte de unhas '.$token, 'service_category_id' => $nails->id]);
        $this->serviceCreated(['name' => 'Manicure '.$token, 'service_category_id' => $nails->id]);

        // How many of this test's Services the page lists.
        $listed = "Array.from(document.querySelectorAll('li h2')).filter((h) => h.textContent.includes('{$token}')).length";

        $this->browse(function (Browser $browser) use ($token, $nails, $listed) {
            $browser->resize(1280, 800)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/services')
                ->waitFor('#category_filter')
                // "Todas" is selected by default and listed first, ahead of the categories by name only.
                ->assertSeeIn('#category_filter', 'Todas')
                ->click('#category_filter')
                ->waitFor('input[cmdk-input]')
                ->assertScript("document.querySelector('[cmdk-item]').textContent.trim()", 'Todas')
                ->type('input[cmdk-input]', 'unhas '.$token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $nails->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitUntil("window.location.search === '?category={$nails->id}'")
                ->waitUntil($listed.' === 2')
                ->assertSeeIn('#category_filter', $nails->name)
                // The name search narrows within the category, ignoring case.
                ->type('#service_search', 'CORTE')
                ->waitUntil("window.location.search === '?category={$nails->id}&search=CORTE'")
                ->waitUntil($listed.' === 1')
                ->assertSee('Corte de unhas '.$token)
                // Both filters survive a reload.
                ->refresh()
                ->waitFor('#category_filter')
                ->assertSeeIn('#category_filter', $nails->name)
                ->assertInputValue('#service_search', 'CORTE')
                ->assertScript($listed, 1)
                // Back to every category, the search alone finds both Cortes.
                ->click('#category_filter')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', 'todas')
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', 'Todas')
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->waitUntil("window.location.search === '?search=CORTE'")
                ->waitUntil($listed.' === 2')
                // With no match the page says so, and "Limpar filtros" clears both filters.
                ->type('#service_search', 'zzz'.$token)
                ->waitForText('Nenhum serviço corresponde a este filtro.')
                ->assertScript($listed, 0)
                ->press('Limpar filtros')
                ->waitUntil("window.location.search === ''")
                ->waitUntil($listed.' === 3')
                ->assertInputValue('#service_search', '')
                ->assertSeeIn('#category_filter', 'Todas')
                ->assertDontSee('Nenhum serviço corresponde a este filtro.');
        });
    }
}
