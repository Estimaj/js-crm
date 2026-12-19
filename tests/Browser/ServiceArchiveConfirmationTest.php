<?php

namespace Tests\Browser;

use App\Models\Service;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Archiving a Service on the Serviços e preços page goes through the shared confirmation dialog, not the
 * browser's own. Escape cancels and changes nothing, and confirming archives the Service and closes the dialog.
 */
class ServiceArchiveConfirmationTest extends DuskTestCase
{
    public function test_archiving_a_service_through_the_dialog_works(): void
    {
        $service = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6)]);
        $menu = 'button[aria-label="Ações de '.$service->name.'"]';
        $archive = '//*[@role="menuitem"][contains(., "Arquivar")]';

        $this->browse(function (Browser $browser) use ($service, $menu, $archive) {
            $browser->resize(1280, 800)
                ->visit('/login')
                ->type('#email', 'test@example.com')
                ->type('#password', 'password')
                ->press('button[type="submit"]')
                ->waitUntil("window.location.pathname !== '/login'", 15)
                ->visit('/services')
                ->waitFor($menu)
                ->click($menu)
                ->waitFor($archive)
                ->click($archive)
                ->waitFor('[role="dialog"]')
                ->assertSeeIn('[role="dialog"]', 'Arquivar "'.$service->name.'"?')
                ->assertSeeIn('[role="dialog"]', 'Deixa de aparecer na lista e na marcação, mas o histórico é mantido.')
                // A destructive confirmation starts with focus on Cancelar.
                ->assertScript("document.activeElement.textContent.trim() === 'Cancelar'", true)
                // Escape cancels: the dialog closes, focus returns to the row's button and nothing is archived.
                ->keys('[role="dialog"]', '{escape}')
                ->waitUntilMissing('[role="dialog"]')
                ->assertScript('document.activeElement === document.querySelector('.json_encode($menu).')', true)
                ->assertSee($service->name);

            $this->assertNull(Service::withTrashed()->findOrFail($service->id)->deleted_at);

            $browser->click($menu)
                ->waitFor($archive)
                ->click($archive)
                ->waitFor('[role="dialog"]')
                ->click('//*[@role="dialog"]//button[normalize-space()="Arquivar"]')
                ->waitUntilMissing('[role="dialog"]')
                ->waitUntilMissing($menu)
                ->assertDontSee($service->name);
        });

        $this->assertNotNull(Service::withTrashed()->findOrFail($service->id)->deleted_at);
    }
}
