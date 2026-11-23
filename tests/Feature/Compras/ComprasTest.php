<?php

namespace Tests\Feature\Compras;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ComprasTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->supplier = Supplier::factory()->create(['name' => 'Beleza SA']);
        // A package holds 60 ml.
        $this->product = Product::factory()->create(['name' => 'Tinta', 'unit' => 'ml', 'content_quantity' => 60_000, 'total_cost' => 6_000]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'purchase_date' => '2026-11-20',
            'lines' => [['product_id' => $this->product->id, 'packages' => '3', 'total_paid' => '18,00']],
        ], $overrides);
    }

    private function underReview(): Purchase
    {
        $this->actingAs($this->user)->post('/compras', $this->payload())->assertRedirect();

        return Purchase::query()->latest('id')->firstOrFail();
    }

    private function confirmed(): Purchase
    {
        $purchase = $this->underReview();
        $this->actingAs($this->user)->post("/compras/{$purchase->id}/confirmar")->assertRedirect();

        return $purchase->refresh();
    }

    private function stock(): int
    {
        return (int) StockMovement::query()->where('product_id', $this->product->id)->sum('quantity');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/compras')->assertRedirect('/login');
        $this->post('/compras', $this->payload())->assertRedirect('/login');
    }

    public function test_a_new_purchase_is_under_review_and_adds_no_stock(): void
    {
        $purchase = $this->underReview();

        $this->assertSame('under_review', $purchase->status);
        $this->assertNull($purchase->confirmed_at);
        $line = $purchase->lines()->sole();
        $this->assertSame(180_000, $line->units_received);
        $this->assertSame(18_000, $line->total_paid);
        $this->assertNull($line->unit_cost);
        $this->assertSame(0, $this->stock());
    }

    public function test_confirming_sets_unit_cost_and_creates_one_inbound_movement_per_line(): void
    {
        $other = Product::factory()->create(['unit' => 'g', 'content_quantity' => 3_000, 'total_cost' => 1_000]);
        $this->actingAs($this->user)->post('/compras', $this->payload([
            'lines' => [
                ['product_id' => $this->product->id, 'packages' => '3', 'total_paid' => '18'],
                ['product_id' => $other->id, 'packages' => '1', 'total_paid' => '1'],
            ],
        ]));
        $purchase = Purchase::query()->sole();

        $this->actingAs($this->user)->post("/compras/{$purchase->id}/confirmar")->assertRedirect("/compras/{$purchase->id}");

        $purchase->refresh();
        $this->assertSame('confirmed', $purchase->status);
        $this->assertNotNull($purchase->confirmed_at);

        $first = $purchase->lines()->orderBy('id')->first();
        // 18 € for 180 ml: 0,10 €/ml.
        $this->assertSame(100, $first->unit_cost);
        // 1 € for 3 g: 0,333 €/g, rounded to the thousandth.
        $this->assertSame(333, $purchase->lines()->where('product_id', $other->id)->sole()->unit_cost);

        $movements = StockMovement::query()->where('type', 'inbound')->orderBy('id')->get();
        $this->assertCount(2, $movements);
        $this->assertSame($first->id, $movements[0]->purchase_line_id);
        $this->assertSame(180_000, $movements[0]->quantity);
        $this->assertSame(100, $movements[0]->unit_cost);
        $this->assertSame(18_000, $movements[0]->total_cost);
        $this->assertSame($this->user->id, $movements[0]->created_by);
        $this->assertSame(180_000, $this->stock());
    }

    public function test_confirming_twice_adds_stock_only_once(): void
    {
        $purchase = $this->confirmed();

        $this->actingAs($this->user)->post("/compras/{$purchase->id}/confirmar")->assertSessionHasErrors('confirm');

        $this->assertSame(180_000, $this->stock());
    }

    public function test_a_purchase_without_lines_cannot_be_confirmed(): void
    {
        $purchase = Purchase::factory()->create(['supplier_id' => $this->supplier->id]);

        $this->actingAs($this->user)->post("/compras/{$purchase->id}/confirmar")->assertSessionHasErrors('confirm');

        $this->assertSame('under_review', $purchase->refresh()->status);
    }

    public function test_lines_can_be_edited_while_under_review(): void
    {
        $purchase = $this->underReview();

        $this->actingAs($this->user)->put("/compras/{$purchase->id}", $this->payload([
            'lines' => [['product_id' => $this->product->id, 'packages' => '1', 'total_paid' => '7,5']],
        ]))->assertRedirect("/compras/{$purchase->id}");

        $line = $purchase->lines()->sole();
        $this->assertSame(60_000, $line->units_received);
        $this->assertSame(7_500, $line->total_paid);
    }

    public function test_an_under_review_purchase_can_be_saved_after_its_supplier_and_product_are_archived(): void
    {
        $purchase = $this->underReview();
        $this->supplier->delete();
        $this->product->delete();

        $this->actingAs($this->user)->put("/compras/{$purchase->id}", $this->payload([
            'lines' => [['product_id' => $this->product->id, 'packages' => '2', 'total_paid' => '12']],
        ]))->assertRedirect("/compras/{$purchase->id}")->assertSessionHasNoErrors();

        $this->assertSame(120_000, $purchase->lines()->sole()->units_received);
        $this->actingAs($this->user)->post('/compras', $this->payload())->assertSessionHasErrors(['supplier_id', 'lines.0.product_id']);
    }

    public function test_a_confirmed_purchase_cannot_be_edited(): void
    {
        $purchase = $this->confirmed();

        $this->actingAs($this->user)->put("/compras/{$purchase->id}", $this->payload([
            'lines' => [['product_id' => $this->product->id, 'packages' => '9', 'total_paid' => '1']],
        ]))->assertForbidden();
        $this->actingAs($this->user)->get("/compras/{$purchase->id}/edit")->assertRedirect("/compras/{$purchase->id}");

        $this->assertSame(180_000, $purchase->lines()->sole()->units_received);
    }

    public function test_deleting_a_purchase_under_review_creates_no_movements(): void
    {
        $purchase = $this->underReview();

        $this->actingAs($this->user)->delete("/compras/{$purchase->id}")->assertRedirect('/compras');

        $this->assertSoftDeleted($purchase);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_deleting_a_confirmed_purchase_soft_deletes_it_and_reverses_its_stock(): void
    {
        $purchase = $this->confirmed();
        $inbound = StockMovement::query()->where('type', 'inbound')->sole();

        $this->actingAs($this->user)->delete("/compras/{$purchase->id}")->assertRedirect('/compras');

        $this->assertSoftDeleted($purchase);
        $reversal = StockMovement::query()->where('type', 'reversal')->sole();
        $this->assertSame($inbound->id, $reversal->reverses_movement_id);
        $this->assertSame(-180_000, $reversal->quantity);
        $this->assertSame(0, $this->stock());
        $this->assertSame(180_000, $inbound->refresh()->quantity);
    }

    public function test_validation_rejects_bad_purchases(): void
    {
        $archived = Supplier::factory()->create();
        $archived->delete();

        $this->actingAs($this->user)->post('/compras', $this->payload(['lines' => [], 'purchase_date' => 'ontem']))
            ->assertSessionHasErrors(['lines', 'purchase_date']);
        $this->actingAs($this->user)->post('/compras', $this->payload(['supplier_id' => $archived->id]))
            ->assertSessionHasErrors('supplier_id');
        $this->actingAs($this->user)->post('/compras', $this->payload(['lines' => [['product_id' => 9999, 'packages' => '0', 'total_paid' => '0']]]))
            ->assertSessionHasErrors(['lines.0.product_id', 'lines.0.packages', 'lines.0.total_paid']);
        $this->actingAs($this->user)->post('/compras', $this->payload(['lines' => [['product_id' => $this->product->id, 'packages' => '1,5', 'total_paid' => 'abc']]]))
            ->assertSessionHasErrors(['lines.0.packages', 'lines.0.total_paid']);

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_the_index_lists_purchases_under_review_first_and_can_filter(): void
    {
        $confirmed = $this->confirmed();
        $review = $this->underReview();
        $confirmed->update(['purchase_date' => '2026-11-25']);

        $this->actingAs($this->user)->get('/compras')->assertInertia(fn (Assert $page) => $page
            ->component('compras/index')
            ->where('under_review_count', 1)
            ->where('purchases.0.id', $review->id)
            ->where('purchases.0.status', 'under_review')
            ->where('purchases.1.id', $confirmed->id)
            ->where('purchases.1.supplier', 'Beleza SA')
            ->where('purchases.1.total', "18,00\u{00A0}€"));

        $this->actingAs($this->user)->get('/compras?estado=under_review')->assertInertia(fn (Assert $page) => $page
            ->has('purchases', 1)
            ->where('purchases.0.id', $review->id));
    }

    public function test_the_product_page_shows_its_cost_history(): void
    {
        $this->confirmed();
        $deleted = $this->confirmed();
        $this->underReview();
        $this->actingAs($this->user)->delete("/compras/{$deleted->id}");

        $this->actingAs($this->user)->get("/produtos/{$this->product->id}")->assertInertia(fn (Assert $page) => $page
            ->has('cost_history', 1)
            ->where('cost_history.0.supplier', 'Beleza SA')
            ->where('cost_history.0.date', '20/11/2026')
            ->where('cost_history.0.unit_cost', "0,10\u{00A0}€/ml"));
    }

    public function test_the_supplier_page_lists_its_purchases(): void
    {
        $purchase = $this->confirmed();
        Purchase::factory()->create();

        $this->actingAs($this->user)->get("/fornecedores/{$this->supplier->id}")->assertInertia(fn (Assert $page) => $page
            ->component('fornecedores/show')
            ->has('purchases', 1)
            ->where('purchases.0.id', $purchase->id)
            ->where('purchases.0.status', 'confirmed'));
    }
}
