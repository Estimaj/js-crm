<?php

namespace Tests\Feature\Purchases;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseVatRateTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_vat_rate_defaults_to_23(): void
    {
        $purchase = Purchase::query()->create(['supplier_id' => Supplier::factory()->create()->id, 'purchase_date' => '2026-11-01']);

        $this->assertSame(23, $purchase->fresh()->vat_rate);
    }

    public function test_the_factory_and_the_cast_know_the_vat_rate(): void
    {
        $purchase = Purchase::factory()->create(['vat_rate' => 0])->fresh();

        $this->assertSame(0, $purchase->vat_rate);
        $this->assertSame(23, Purchase::factory()->create()->fresh()->vat_rate);
    }

    public function test_the_migration_backfills_existing_purchases_with_23(): void
    {
        $migration = require database_path('migrations/2026_11_25_100002_add_vat_rate_to_purchases_table.php');
        $supplier = Supplier::factory()->create();

        $migration->down();
        $id = DB::table('purchases')->insertGetId([
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-10-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $migration->up();

        $this->assertSame(23, Purchase::query()->findOrFail($id)->vat_rate);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => Supplier::factory()->create()->id,
            'purchase_date' => '2026-11-20',
            'lines' => [['product_id' => Product::factory()->create()->id, 'packages' => '1', 'total_paid' => '12,30']],
        ], $overrides);
    }

    public function test_a_new_purchase_is_saved_with_the_default_23(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/purchases/create')->assertOk();
        $this->post('/purchases', $this->payload(['vat_rate' => 23]))->assertRedirect();

        $this->assertSame(23, Purchase::query()->latest('id')->firstOrFail()->vat_rate);
    }

    public function test_zero_can_be_set_and_edited(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/purchases', $this->payload(['vat_rate' => 0]))->assertRedirect();
        $purchase = Purchase::query()->latest('id')->firstOrFail();
        $this->assertSame(0, $purchase->vat_rate);

        $this->get("/purchases/{$purchase->id}/edit")->assertInertia(fn (Assert $page) => $page->where('purchase.vat_rate', 0));

        $this->put("/purchases/{$purchase->id}", $this->payload(['vat_rate' => 23, 'supplier_id' => $purchase->supplier_id]))->assertRedirect();
        $this->assertSame(23, $purchase->fresh()->vat_rate);

        $this->put("/purchases/{$purchase->id}", $this->payload(['vat_rate' => 0, 'supplier_id' => $purchase->supplier_id]))->assertRedirect();
        $this->assertSame(0, $purchase->fresh()->vat_rate);
    }

    public function test_other_rates_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([6, 13, -1, 'abc', ''] as $rate) {
            $this->post('/purchases', $this->payload(['vat_rate' => $rate]))->assertSessionHasErrors('vat_rate');
        }

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_the_purchase_page_shows_its_rate(): void
    {
        $this->actingAs(User::factory()->create());
        $purchase = Purchase::factory()->create(['vat_rate' => 0]);

        $this->get("/purchases/{$purchase->id}")->assertInertia(fn (Assert $page) => $page->where('purchase.vat_rate', 0));
    }
}
