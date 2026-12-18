<?php

namespace Tests\Browser;

use App\Models\ServiceCategory;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Eliminating a category with active Services on the Categorias page is refused: the confirmation dialog
 * warns about it, and the refusal, which names the category and the number of Services, shows on its row.
 */
class ServiceCategoryDeleteRefusalTest extends DuskTestCase
{
    public function test_eliminating_a_category_with_active_services_shows_the_refusal_on_its_row(): void
    {
        $category = $this->serviceCategoryCreated(['name' => 'Cabelo Dusk '.Str::random(6)]);
        $this->serviceCreated(['service_category_id' => $category->id]);
        $this->serviceCreated(['service_category_id' => $category->id]);
        $button = 'button[aria-label="Eliminar '.$category->name.'"]';
        $row = '//tr[.//button[@aria-label="Eliminar '.$category->name.'"]]';
        $refusal = 'Não é possível eliminar "'.$category->name.'": tem 2 serviços ativos.';

        $this->browse(function (Browser $browser) use ($button, $row, $refusal) {
            $browser->resize(1280, 800)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/service-categories')
                ->waitFor($button)
                ->click($button)
                ->waitFor('[role="dialog"]')
                ->assertSeeIn('[role="dialog"]', 'Uma categoria com serviços ativos não pode ser eliminada.')
                ->click('//*[@role="dialog"]//button[normalize-space()="Eliminar"]')
                ->waitUntilMissing('[role="dialog"]')
                ->waitForText($refusal)
                ->assertSeeIn($row, $refusal);
        });

        $this->assertNull(ServiceCategory::withTrashed()->findOrFail($category->id)->deleted_at);
    }
}
