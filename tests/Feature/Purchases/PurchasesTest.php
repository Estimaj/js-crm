<?php

namespace Tests\Feature\Purchases;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchasesTest extends TestCase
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

    public function test_old_portuguese_addresses_return_404_without_redirect(): void
    {
        $purchase = Purchase::factory()->create();

        $this->actingAs($this->user)->get('/compras')->assertNotFound();
        $this->actingAs($this->user)->get("/compras/{$purchase->id}")->assertNotFound();
        $this->actingAs($this->user)->post("/compras/{$purchase->id}/confirmar")->assertNotFound();
    }

    public function test_the_supplier_link_opens_a_new_purchase_with_that_supplier_chosen(): void
    {
        $this->actingAs($this->user)->get("/purchases/create?supplier={$this->supplier->id}")->assertInertia(fn (Assert $page) => $page
            ->component('purchases/form')
            ->where('supplier_id', $this->supplier->id));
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
            'vat_rate' => 23,
            'lines' => [['product_id' => $this->product->id, 'packages' => '3', 'total_paid' => '18,00']],
        ], $overrides);
    }

    private function underReview(): Purchase
    {
        $this->actingAs($this->user)->post('/purchases', $this->payload())->assertRedirect();

        return Purchase::query()->latest('id')->firstOrFail();
    }

    private function confirmed(): Purchase
    {
        $purchase = $this->underReview();
        $this->actingAs($this->user)->post("/purchases/{$purchase->id}/confirm")->assertRedirect();

        return $purchase->refresh();
    }

    private function stock(): int
    {
        return (int) StockMovement::query()->where('product_id', $this->product->id)->sum('quantity');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/purchases')->assertRedirect('/login');
        $this->post('/purchases', $this->payload())->assertRedirect('/login');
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
        $this->actingAs($this->user)->post('/purchases', $this->payload([
            'lines' => [
                ['product_id' => $this->product->id, 'packages' => '3', 'total_paid' => '18'],
                ['product_id' => $other->id, 'packages' => '1', 'total_paid' => '1'],
            ],
        ]));
        $purchase = Purchase::query()->sole();

        $this->actingAs($this->user)->post("/purchases/{$purchase->id}/confirm")->assertRedirect("/purchases/{$purchase->id}");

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

        $this->actingAs($this->user)->post("/purchases/{$purchase->id}/confirm")->assertSessionHasErrors('confirm');

        $this->assertSame(180_000, $this->stock());
    }

    public function test_a_purchase_without_lines_cannot_be_confirmed(): void
    {
        $purchase = Purchase::factory()->create(['supplier_id' => $this->supplier->id]);

        $this->actingAs($this->user)->post("/purchases/{$purchase->id}/confirm")->assertSessionHasErrors('confirm');

        $this->assertSame('under_review', $purchase->refresh()->status);
    }

    public function test_lines_can_be_edited_while_under_review(): void
    {
        $purchase = $this->underReview();

        $this->actingAs($this->user)->put("/purchases/{$purchase->id}", $this->payload([
            'lines' => [['product_id' => $this->product->id, 'packages' => '1', 'total_paid' => '7,5']],
        ]))->assertRedirect("/purchases/{$purchase->id}");

        $line = $purchase->lines()->sole();
        $this->assertSame(60_000, $line->units_received);
        $this->assertSame(7_500, $line->total_paid);
    }

    public function test_an_under_review_purchase_can_be_saved_after_its_supplier_and_product_are_archived(): void
    {
        $purchase = $this->underReview();
        $this->supplier->delete();
        $this->product->delete();

        $this->actingAs($this->user)->put("/purchases/{$purchase->id}", $this->payload([
            'lines' => [['product_id' => $this->product->id, 'packages' => '2', 'total_paid' => '12']],
        ]))->assertRedirect("/purchases/{$purchase->id}")->assertSessionHasNoErrors();

        $this->assertSame(120_000, $purchase->lines()->sole()->units_received);
        $this->actingAs($this->user)->post('/purchases', $this->payload())->assertSessionHasErrors(['supplier_id', 'lines.0.product_id']);
    }

    public function test_a_confirmed_purchase_cannot_be_edited(): void
    {
        $purchase = $this->confirmed();

        $this->actingAs($this->user)->put("/purchases/{$purchase->id}", $this->payload([
            'lines' => [['product_id' => $this->product->id, 'packages' => '9', 'total_paid' => '1']],
        ]))->assertForbidden();
        $this->actingAs($this->user)->get("/purchases/{$purchase->id}/edit")->assertRedirect("/purchases/{$purchase->id}");

        $this->assertSame(180_000, $purchase->lines()->sole()->units_received);
    }

    public function test_deleting_a_purchase_under_review_creates_no_movements(): void
    {
        $purchase = $this->underReview();

        $this->actingAs($this->user)->delete("/purchases/{$purchase->id}")->assertRedirect('/purchases');

        $this->assertSoftDeleted($purchase);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_deleting_a_confirmed_purchase_soft_deletes_it_and_reverses_its_stock(): void
    {
        $purchase = $this->confirmed();
        $inbound = StockMovement::query()->where('type', 'inbound')->sole();

        $this->actingAs($this->user)->delete("/purchases/{$purchase->id}")->assertRedirect('/purchases');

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

        $this->actingAs($this->user)->post('/purchases', $this->payload(['lines' => [], 'purchase_date' => 'ontem']))
            ->assertSessionHasErrors(['lines', 'purchase_date']);
        $this->actingAs($this->user)->post('/purchases', $this->payload(['supplier_id' => $archived->id]))
            ->assertSessionHasErrors('supplier_id');
        $this->actingAs($this->user)->post('/purchases', $this->payload(['lines' => [['product_id' => 9999, 'packages' => '0', 'total_paid' => '0']]]))
            ->assertSessionHasErrors(['lines.0.product_id', 'lines.0.packages', 'lines.0.total_paid']);
        $this->actingAs($this->user)->post('/purchases', $this->payload(['lines' => [['product_id' => $this->product->id, 'packages' => '1,5', 'total_paid' => 'abc']]]))
            ->assertSessionHasErrors(['lines.0.packages', 'lines.0.total_paid']);

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_the_index_lists_purchases_under_review_first_and_can_filter(): void
    {
        $confirmed = $this->confirmed();
        $review = $this->underReview();
        $confirmed->update(['purchase_date' => '2026-11-25']);

        $this->actingAs($this->user)->get('/purchases')->assertInertia(fn (Assert $page) => $page
            ->component('purchases/index')
            ->where('under_review_count', 1)
            ->where('purchases.data.0.id', $review->id)
            ->where('purchases.data.0.status', 'under_review')
            ->where('purchases.data.1.id', $confirmed->id)
            ->where('purchases.data.1.supplier', 'Beleza SA')
            ->where('purchases.data.1.total', "18,00\u{00A0}€"));

        $this->actingAs($this->user)->get('/purchases?status=under_review')->assertInertia(fn (Assert $page) => $page
            ->has('purchases.data', 1)
            ->where('purchases.data.0.id', $review->id));
    }

    public function test_the_product_page_shows_its_cost_history(): void
    {
        $this->confirmed();
        $deleted = $this->confirmed();
        $this->underReview();
        $this->actingAs($this->user)->delete("/purchases/{$deleted->id}");

        $this->actingAs($this->user)->get("/products/{$this->product->id}")->assertInertia(fn (Assert $page) => $page
            ->has('cost_history', 1)
            ->where('cost_history.0.supplier', 'Beleza SA')
            ->where('cost_history.0.date', '20/11/2026')
            ->where('cost_history.0.unit_cost', "0,10\u{00A0}€/ml"));
    }

    public function test_the_supplier_page_lists_its_purchases(): void
    {
        $purchase = $this->confirmed();
        Purchase::factory()->create();

        $this->actingAs($this->user)->get("/suppliers/{$this->supplier->id}")->assertInertia(fn (Assert $page) => $page
            ->component('suppliers/show')
            ->has('purchases', 1)
            ->where('purchases.0.id', $purchase->id)
            ->where('purchases.0.status', 'confirmed'));
    }

    public function test_the_stock_summary_counts_only_confirmed_purchases_this_month(): void
    {
        $this->travelTo('2026-11-23 10:00:00');
        $this->confirmed(); // 18 €, 20/11/2026
        $this->underReview(); // not confirmed
        $lastMonth = $this->confirmed();
        $lastMonth->update(['purchase_date' => '2026-10-31']);
        $nextMonth = $this->confirmed();
        $nextMonth->update(['purchase_date' => '2026-12-01']);
        $deleted = $this->confirmed();
        $this->actingAs($this->user)->delete("/purchases/{$deleted->id}");

        $expected = fn (Assert $page) => $page
            ->where('summary.products', 1)
            ->where('summary.below_minimum', 0)
            ->where('summary.purchases_this_month', "18,00\u{00A0}€");

        $this->actingAs($this->user)->get('/purchases')->assertInertia($expected);
        $this->actingAs($this->user)->get('/products')->assertInertia($expected);
    }

    public function test_the_stock_summary_counts_products_below_their_minimum(): void
    {
        $this->product->update(['minimum_quantity' => 1_000_000]);
        $this->confirmed();
        Product::factory()->create(['minimum_quantity' => 0]);

        $this->actingAs($this->user)->get('/products')->assertInertia(fn (Assert $page) => $page
            ->where('summary.products', 2)
            ->where('summary.below_minimum', 1));
    }

    public function test_the_last_purchase_of_a_product_is_its_latest_confirmed_line(): void
    {
        $older = $this->confirmed();
        $older->update(['purchase_date' => '2026-11-02']);
        $latest = $this->confirmed();
        $latest->update(['purchase_date' => '2026-11-10']);
        // Neither under review nor deleted Purchases count, even if they are newer.
        $this->actingAs($this->user)->post('/purchases', $this->payload(['purchase_date' => '2026-11-22']));
        $deleted = $this->confirmed();
        $deleted->update(['purchase_date' => '2026-11-21']);
        $this->actingAs($this->user)->delete("/purchases/{$deleted->id}");
        Product::factory()->create(['name' => 'Zinco']);

        $this->actingAs($this->user)->get('/products')->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.name', 'Tinta')
            ->where('products.data.0.last_purchase', "10/11/2026 · 180\u{00A0}ml · 18,00\u{00A0}€")
            ->where('products.data.1.last_purchase', null));
    }

    public function test_products_and_purchases_are_paginated_by_fifteen(): void
    {
        Product::factory()->count(16)->create();
        Purchase::factory()->count(16)->create(['supplier_id' => $this->supplier->id]);

        $this->actingAs($this->user)->get('/products')->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 15)
            ->where('products.total', 17));
        $this->actingAs($this->user)->get('/products?page=2')->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 2));

        $this->actingAs($this->user)->get('/purchases')->assertInertia(fn (Assert $page) => $page
            ->has('purchases.data', 15)
            ->where('purchases.total', 16));
        $this->actingAs($this->user)->get('/purchases?page=2')->assertInertia(fn (Assert $page) => $page
            ->has('purchases.data', 1));
    }

    public function test_the_purchase_pages_still_load_from_the_stock_tabs(): void
    {
        $purchase = $this->underReview();

        $this->actingAs($this->user)->get('/purchases')->assertOk()->assertInertia(fn (Assert $page) => $page->component('purchases/index'));
        $this->actingAs($this->user)->get('/purchases/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('purchases/form'));
        $this->actingAs($this->user)->get("/purchases/{$purchase->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('purchases/show'));
        $this->actingAs($this->user)->get("/purchases/{$purchase->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page->component('purchases/form'));
    }
}
