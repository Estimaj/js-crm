<?php

namespace Tests\Browser;

use App\Models\Purchase;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Finding a Supplier and a Product on the Purchase form. The Fornecedor field and each line's Produto field are
 * searchable selects: the Supplier search matches the name, the Produto search matches the label "name (embalagem de X)"
 * including the package text, a line added after a search is searchable straight away, and an empty required field blocks
 * the save through the browser's own check. The IVA field stays a plain dropdown.
 */
class PurchaseFormSearchTest extends DuskTestCase
{
    public function test_the_supplier_and_product_line_searches_find_by_name_and_package(): void
    {
        $token = 'dusk'.strtolower(Str::random(6));
        $acme = $this->supplierCreated(['name' => 'Acme '.$token]);
        $this->supplierCreated(['name' => 'Beta '.$token]);
        $this->productCreated(['name' => 'Champô '.$token, 'unit' => 'g', 'content_quantity' => 987_000]);
        // A long name, like the seeded "Coloração 8.1 Louro Claro Acinzentado", to check the line still fits at phone width.
        $tinta = 'Tinta Louro Claro Acinzentado '.$token;
        $tintaLabel = $tinta.' (embalagem de 654 g)';
        $this->productCreated(['name' => $tinta, 'unit' => 'g', 'content_quantity' => 654_000]);

        $this->browse(function (Browser $browser) use ($token, $acme, $tintaLabel) {
            $this->openNewPurchaseForm($browser)
                // The Fornecedor search finds a Supplier by its name, whatever the case.
                ->click('#supplier_id')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 2")
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', strtoupper('acme '.$token))
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $acme->name)
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'zzz'.$token)
                ->waitForText('Nenhum fornecedor encontrado.')
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'acme '.$token)
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', $acme->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#supplier_id', $acme->name)
                // The first line's Produto keeps its label and is found by name.
                ->click('#product-0')
                ->waitFor('input[cmdk-input]')
                ->assertSeeIn('#product-0', 'Pesquisar produto…')
                ->type('input[cmdk-input]', $token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 2")
                ->assertSeeIn('[cmdk-list]', 'Champô '.$token.' (embalagem de 987 g)')
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'champo '.$token)
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'zzz'.$token)
                ->waitForText('Nenhum produto encontrado.')
                // The package text shown is searchable: "embalagem de 654" finds Tinta only.
                ->clear('input[cmdk-input]')
                ->type('input[cmdk-input]', 'embalagem de 654')
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', $tintaLabel)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#product-0', $tintaLabel)
                // A line added after a search is searchable straight away.
                ->clickAtXPath('//button[contains(., "Adicionar linha")]')
                ->waitFor('#product-1')
                ->assertSeeIn('#product-1', 'Pesquisar produto…')
                ->click('#product-1')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', '987')
                ->waitUntil("document.querySelectorAll('[cmdk-item]').length === 1")
                ->assertSeeIn('[cmdk-list]', 'Champô '.$token)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#product-1', 'Champô '.$token.' (embalagem de 987 g)')
                // The IVA field stays a plain dropdown.
                ->assertScript("document.querySelector('#vat_rate').tagName", 'SELECT')
                // At phone width, with the long Produto label chosen, the page does not scroll sideways and every field of
                // the line stays inside the card; each open list is as wide as its field.
                ->resize(390, 844)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript($this->insideCard('#product-0'), true)
                ->assertScript($this->insideCard('#packages-0'), true)
                ->assertScript($this->insideCard('#total-0'), true)
                ->click('#supplier_id')
                ->waitFor('input[cmdk-input]')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript($this->listAsWideAsField('#supplier_id'), true)
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                ->click('#product-0')
                ->waitFor('input[cmdk-input]')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript($this->listAsWideAsField('#product-0'), true);
        });
    }

    public function test_an_empty_supplier_or_product_blocks_the_save(): void
    {
        $supplier = $this->supplierCreated(['name' => 'Fornecedor Dusk '.Str::random(6)]);
        $this->productCreated(['name' => 'Produto Dusk '.Str::random(6)]);
        $purchases = Purchase::query()->count();

        $this->browse(function (Browser $browser) use ($supplier) {
            $this->openNewPurchaseForm($browser)
                // Close the list without picking: Escape leaves the Fornecedor empty.
                ->click('#supplier_id')
                ->waitFor('input[cmdk-input]')
                ->keys('input[cmdk-input]', '{escape}')
                ->waitUntilMissing('input[cmdk-input]')
                ->assertSeeIn('#supplier_id', 'Pesquisar fornecedor…')
                ->type('#packages-0', '1')
                ->type('#total-0', '10')
                ->press('Guardar')
                // The page stays on the form, and the browser flags the Fornecedor and the Produto, the only two empty fields.
                ->assertPathIs('/purchases/create')
                ->assertScript("document.querySelectorAll('form input:invalid').length", 2)
                ->assertScript("document.querySelector('#supplier_id').parentElement.querySelector('input:invalid') !== null", true)
                ->assertScript("document.querySelector('#product-0').parentElement.querySelector('input:invalid') !== null", true)
                // Pick the Supplier: the Produto is then the only one left.
                ->click('#supplier_id')
                ->waitFor('input[cmdk-input]')
                ->type('input[cmdk-input]', $supplier->name)
                ->waitForTextIn('[cmdk-item][aria-selected="true"]', $supplier->name)
                ->keys('input[cmdk-input]', '{enter}')
                ->waitUntilMissing('input[cmdk-input]')
                ->press('Guardar')
                ->assertPathIs('/purchases/create')
                ->assertScript("document.querySelectorAll('form input:invalid').length", 1)
                ->assertScript("document.querySelector('#product-0').parentElement.querySelector('input:invalid') !== null", true);
        });

        $this->assertSame($purchases, Purchase::query()->count());
    }

    /** A script that is true when the field's right edge is within the right edge of the line's bordered box. */
    private function insideCard(string $field): string
    {
        return "document.querySelector('{$field}').getBoundingClientRect().right <= document.querySelector('{$field}').closest('.rounded-md.border').getBoundingClientRect().right + 1";
    }

    /** A script that is true when the open list is as wide as the field it belongs to. */
    private function listAsWideAsField(string $field): string
    {
        return "Math.abs(document.querySelector('[cmdk-root]').closest('[data-radix-popper-content-wrapper]').getBoundingClientRect().width - document.querySelector('{$field}').getBoundingClientRect().width) < 2";
    }

    /** Signs in and opens the new Purchase form, waiting until the Fornecedor field is there. */
    private function openNewPurchaseForm(Browser $browser): Browser
    {
        return $browser->resize(1280, 800)
            ->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15)
            ->visit('/purchases/create')
            ->waitFor('#supplier_id');
    }
}
