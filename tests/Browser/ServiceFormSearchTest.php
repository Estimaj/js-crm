<?php

namespace Tests\Browser;

use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a category and a Product on the Service form. The Categoria field and each product line's
 * Produto field are searchable selects: the search matches the name, a search with no match says so,
 * and an empty required field blocks the save through the browser's own check. With no categories the
 * Categoria field shows only its placeholder, with no link: Staff create a category from the
 * Categorias link in the Serviços header.
 */
class ServiceFormSearchTest extends DuskTestCase
{
    public function test_the_category_and_product_searches_find_by_name(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        $hair = $this->serviceCategoryCreated(['name' => 'Cabelo '.$token]);
        $this->serviceCategoryCreated(['name' => 'Barba '.$token]);
        $this->productCreated(['name' => 'Champô '.$token]);
        $this->productCreated(['name' => 'Tinta '.$token]);

        $this->browse(function (Browser $browser) use ($token, $hair) {
            $this->openNewServiceForm($browser)
                // The Categoria search finds a category by its name, whatever the case.
                ->click('#service_category_id')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 2")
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
                ->assertSeeIn('#service_category_id', $hair->name)
                // A product line has a Produto field that is searched the same way.
                ->clickAtXPath('//button[contains(., "Adicionar produto")]')
                ->waitFor('#product-0')
                ->assertSeeIn('#product-0', 'Pesquisar produto…')
                ->click('#product-0')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 2")
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'tinta')
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', 'Tinta '.$token)
                // The Produto search ignores accents: "champo" finds "Champô".
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'champo '.$token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', 'Champô '.$token)
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'zzz'.$token)
                ->waitForText('Nenhum produto encontrado.')
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'tinta')
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', 'Tinta '.$token)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#product-0', 'Tinta '.$token)
                // At phone width the page does not scroll sideways and the list is as wide as its field.
                ->resize(390, 844)
                ->click('#service_category_id')
                ->waitFor('input[cmdk-input]')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript($this->listAsWideAsField('#service_category_id'), true)
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                // The Produto list, opened at phone width, is as wide as its field too.
                ->click('#product-0')
                ->waitFor('input[cmdk-input]')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript($this->listAsWideAsField('#product-0'), true);
        });
    }

    public function test_an_empty_category_or_product_blocks_the_save(): void
    {
        $category = $this->serviceCategoryCreated(['name' => 'Categoria Dusk '.Str::random(6)]);
        $this->productCreated(['name' => 'Produto Dusk '.Str::random(6)]);
        $services = Service::query()->count();

        $this->browse(function (Browser $browser) use ($category) {
            $this->openNewServiceForm($browser)
                // Close the list without picking: Escape leaves the Categoria empty.
                ->click('#service_category_id')
                ->waitFor('input[cmdk-input]')
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#service_category_id', 'Pesquisar categoria…')
                ->clickAtXPath('//button[contains(., "Adicionar produto")]')
                ->waitFor('#product-0')
                ->type('#name', 'Serviço Dusk')
                ->type('#duration_minutes', '30')
                ->type('#price', '10')
                ->type('#quantity-0', '1')
                ->press('Guardar')
                // The page stays on the form, and the browser flags the Categoria and the Produto, the only two empty fields.
                ->assertPathIs('/services/create')
                ->assertScript("document.querySelectorAll('form input:invalid').length", 2)
                ->assertScript("document.querySelector('#service_category_id').parentElement.querySelector('input:invalid') !== null", true)
                ->assertScript("document.querySelector('#product-0').parentElement.querySelector('input:invalid') !== null", true)
                // Pick the category: the Produto is then the only one left.
                ->click('#service_category_id')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $category->name)
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', $category->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->press('Guardar')
                ->assertPathIs('/services/create')
                ->assertScript("document.querySelectorAll('form input:invalid').length", 1)
                ->assertScript("document.querySelector('#product-0').parentElement.querySelector('input:invalid') !== null", true);
        });

        $this->assertSame($services, Service::query()->count());
    }

    /**
     * With no category at all, the Categoria field shows only its placeholder: no "create a category"
     * link in the field or its list, and the form cannot be saved. The Categorias link in the Serviços
     * header is still there. The categories already in the database are archived for the test and restored after it.
     */
    public function test_with_no_categories_the_category_field_shows_only_its_placeholder(): void
    {
        $setAside = ServiceCategory::query()->pluck('id')->all();
        ServiceCategory::query()->whereKey($setAside)->delete();

        try {
            $this->assertCategoryFieldShowsOnlyItsPlaceholder();
        } finally {
            ServiceCategory::onlyTrashed()->whereKey($setAside)->restore();
        }
    }

    private function assertCategoryFieldShowsOnlyItsPlaceholder(): void
    {
        $services = Service::query()->count();

        $this->browse(function (Browser $browser) {
            $this->openNewServiceForm($browser)
                ->assertSeeIn('#service_category_id', 'Pesquisar categoria…')
                ->assertDontSee('Não há categorias')
                ->assertDontSee('Criar categoria')
                ->assertScript("document.querySelectorAll('form a[href=\"/service-categories\"]').length", 0)
                ->click('#service_category_id')
                ->waitFor('input[cmdk-input]')
                ->assertScript("document.querySelectorAll('[cmdk-item]').length", 0)
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                ->type('#name', 'Serviço Dusk')
                ->type('#duration_minutes', '30')
                ->type('#price', '10')
                ->press('Guardar')
                ->assertPathIs('/services/create')
                ->assertScript("document.querySelector('#service_category_id').parentElement.querySelector('input:invalid') !== null", true)
                // Staff create a category from the Categorias link in the Serviços header.
                ->visit('/services')
                ->waitFor('a[href="/service-categories"]')
                ->click('a[href="/service-categories"]')
                ->waitUntil("window.location.pathname === '/service-categories'");
        });

        $this->assertSame($services, Service::query()->count());
    }

    /** A script that is true when the open list is as wide as the field it belongs to. */
    private function listAsWideAsField(string $field): string
    {
        return "Math.abs(document.querySelector('[cmdk-root]').closest('[data-radix-popper-content-wrapper]').getBoundingClientRect().width - document.querySelector('{$field}').getBoundingClientRect().width) < 2";
    }

    /** Signs in and opens the new Service form, waiting until the Categoria field is there. */
    private function openNewServiceForm(Browser $browser): Browser
    {
        return $browser->resize(1280, 800)
            ->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15)
            ->visit('/services/create')
            ->waitFor('#service_category_id');
    }
}
