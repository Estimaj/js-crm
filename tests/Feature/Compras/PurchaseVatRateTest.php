<?php

namespace Tests\Feature\Compras;

use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
}
