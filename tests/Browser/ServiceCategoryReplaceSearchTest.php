<?php

namespace Tests\Browser;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding the category to move a category's Services to, on the Categorias page. The "Mover os serviços
 * de … para:" field of the Substituir form is a searchable select: the search matches the category
 * name, the category being replaced is not offered, and the field is optional in the browser, so
 * submitting it empty reaches the server, which asks for a destination and moves nothing.
 */
class ServiceCategoryReplaceSearchTest extends DuskTestCase
{
    public function test_the_target_search_finds_a_category_by_name(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        $source = $this->serviceCategoryCreated(['name' => 'Origem '.$token]);
        $hair = $this->serviceCategoryCreated(['name' => 'Cabelo '.$token]);
        $this->serviceCategoryCreated(['name' => 'Barba '.$token]);

        $this->browse(function (Browser $browser) use ($token, $source, $hair) {
            $this->openReplaceForm($browser, $source->name)
                ->assertSee('Mover os serviços de '.$source->name.' para:')
                ->assertSeeIn($this->field(), 'Escolha uma categoria…')
                ->click($this->field())
                ->waitFor('input[cmdk-input]')
                // The search finds a category by its name, whatever the case, and never offers the one being replaced.
                ->type('input[cmdk-input]', $token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 2")
                ->assertDontSeeIn('[cmdk-list]', $source->name)
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', strtoupper('cabelo '.$token))
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $hair->name)
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'zzz'.$token)
                ->waitForText('Nenhuma categoria encontrada.')
                ->assertScript("document.querySelectorAll('[cmdk-item]').length", 0)
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'cabelo '.$token)
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', $hair->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn($this->field(), $hair->name)
                // At phone width the page does not scroll sideways and the list is as wide as its field.
                ->resize(390, 844)
                ->click($this->field())
                ->waitFor('input[cmdk-input]')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript(
                    "Math.abs(document.querySelector('[cmdk-root]').closest('[data-radix-popper-content-wrapper]').getBoundingClientRect().width - document.querySelector('".$this->field()."').getBoundingClientRect().width) < 2",
                    true,
                );
        });
    }

    public function test_the_target_can_be_left_empty_and_nothing_is_moved(): void
    {
        $source = $this->serviceCategoryCreated(['name' => 'Origem Dusk '.Str::random(6)]);
        $this->serviceCategoryCreated(['name' => 'Destino Dusk '.Str::random(6)]);
        $service = $this->serviceCreated(['service_category_id' => $source->id]);

        $this->browse(function (Browser $browser) use ($source) {
            $this->openReplaceForm($browser, $source->name)
                // Close the list without picking: Escape leaves the field empty.
                ->click($this->field())
                ->waitFor('input[cmdk-input]')
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn($this->field(), 'Escolha uma categoria…')
                ->press('Substituir')
                // The browser does not block the submit: the server asks for a destination, and the form stays open.
                ->waitForText('Escolha a categoria de destino.')
                ->assertScript("document.querySelectorAll('form input:invalid').length", 0)
                ->assertSee('Mover os serviços de '.$source->name.' para:');
        });

        $this->assertSame($source->id, $service->fresh()->service_category_id);
    }

    /** The closed field, found by its accessible label: its id is generated. */
    private function field(): string
    {
        return 'button[role="combobox"][aria-label^="Mover os serviços de"]';
    }

    /** Signs in, opens the Categorias page and opens the Substituir form of the category with this name. */
    private function openReplaceForm(Browser $browser, string $name): Browser
    {
        return $browser->resize(1280, 800)
            ->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15)
            ->visit('/service-categories')
            ->waitFor('button[aria-label="Substituir '.$name.'"]')
            ->click('button[aria-label="Substituir '.$name.'"]')
            ->waitFor($this->field());
    }
}
