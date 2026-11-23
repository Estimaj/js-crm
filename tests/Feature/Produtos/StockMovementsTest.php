<?php

namespace Tests\Feature\Produtos;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockMovementsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Joana']);
        // 6 € for 60 ml: 0,10 €/ml.
        $this->product = Product::factory()->create(['unit' => 'ml', 'content_quantity' => 60_000, 'total_cost' => 6_000]);
    }

    private function inbound(int $quantity): StockMovement
    {
        return StockMovement::query()->create([
            'product_id' => $this->product->id,
            'type' => 'inbound',
            'quantity' => $quantity,
            'unit_cost' => 100,
            'total_cost' => intdiv($quantity * 100, 1000),
            'created_by' => $this->user->id,
            'occurred_at' => now(),
        ]);
    }

    private function stock(): int
    {
        return (int) StockMovement::query()->where('product_id', $this->product->id)->sum('quantity');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $movement = $this->inbound(10_000);
        $url = '/produtos/'.$this->product->id;

        $this->get($url)->assertRedirect('/login');
        $this->post($url.'/movimentos', [])->assertRedirect('/login');
        $this->post($url.'/movimentos/'.$movement->id.'/reverter')->assertRedirect('/login');
    }

    public function test_the_product_page_lists_its_movements_newest_first(): void
    {
        $inbound = $this->inbound(50_000);
        $inbound->forceFill(['occurred_at' => now()->subDay()])->save();
        $this->actingAs($this->user)->post('/produtos/'.$this->product->id.'/movimentos', [
            'direction' => 'decrease', 'quantity' => '5', 'reason' => 'Derramado',
        ]);
        StockMovement::query()->create([
            'product_id' => Product::factory()->create()->id,
            'type' => 'inbound',
            'quantity' => 1_000,
            'created_by' => $this->user->id,
            'occurred_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->get('/produtos/'.$this->product->id)
            ->assertInertia(fn (Assert $page) => $page
                ->component('produtos/show')
                ->where('product.stock', "45\u{00A0}ml")
                ->has('movements', 2)
                ->where('movements.0.type', 'adjustment')
                ->where('movements.0.quantity', "-5\u{00A0}ml")
                ->where('movements.0.cost', "-0,50\u{00A0}€")
                ->where('movements.0.reason', 'Derramado')
                ->where('movements.0.recorded_by', 'Joana')
                ->where('movements.0.date', now()->setTimezone(config('app.timezone'))->format('d/m/Y'))
                ->where('movements.1.type', 'inbound')
                ->where('movements.1.quantity', "+50\u{00A0}ml"));
    }

    public function test_an_archived_product_page_is_not_found(): void
    {
        $this->product->delete();

        $this->actingAs($this->user)->get('/produtos/'.$this->product->id)->assertNotFound();
    }

    public function test_an_adjustment_changes_the_stock_and_copies_the_cost(): void
    {
        $this->inbound(10_000);

        $this->actingAs($this->user)
            ->post('/produtos/'.$this->product->id.'/movimentos', [
                'direction' => 'increase', 'quantity' => '2,5', 'reason' => 'Contagem',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/produtos/'.$this->product->id);

        $movement = StockMovement::query()->where('type', 'adjustment')->sole();
        $this->assertSame(2_500, $movement->quantity);
        $this->assertSame(100, $movement->unit_cost);
        $this->assertSame(250, $movement->total_cost);
        $this->assertSame('Contagem', $movement->reason);
        $this->assertSame($this->user->id, $movement->created_by);
        $this->assertSame(12_500, $this->stock());
    }

    public function test_a_decreasing_adjustment_lowers_the_stock(): void
    {
        $this->inbound(10_000);

        $this->actingAs($this->user)->post('/produtos/'.$this->product->id.'/movimentos', [
            'direction' => 'decrease', 'quantity' => '4', 'reason' => 'Fora de prazo',
        ])->assertSessionHasNoErrors();

        $this->assertSame(6_000, $this->stock());
    }

    public function test_an_adjustment_requires_a_reason(): void
    {
        $this->actingAs($this->user)
            ->post('/produtos/'.$this->product->id.'/movimentos', ['direction' => 'increase', 'quantity' => '1', 'reason' => '  '])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_an_adjustment_needs_a_positive_quantity_and_a_direction(): void
    {
        $url = '/produtos/'.$this->product->id.'/movimentos';

        $this->actingAs($this->user)->post($url, ['direction' => 'increase', 'quantity' => '0', 'reason' => 'x'])->assertSessionHasErrors('quantity');
        $this->actingAs($this->user)->post($url, ['direction' => 'increase', 'quantity' => 'abc', 'reason' => 'x'])->assertSessionHasErrors('quantity');
        $this->actingAs($this->user)->post($url, ['direction' => 'sideways', 'quantity' => '1', 'reason' => 'x'])->assertSessionHasErrors('direction');

        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_a_reversal_points_at_the_original_and_cancels_it(): void
    {
        $original = $this->inbound(10_000);

        $this->actingAs($this->user)
            ->post('/produtos/'.$this->product->id.'/movimentos/'.$original->id.'/reverter')
            ->assertSessionHasNoErrors()
            ->assertRedirect('/produtos/'.$this->product->id);

        $reversal = StockMovement::query()->where('type', 'reversal')->sole();
        $this->assertSame($original->id, $reversal->reverses_movement_id);
        $this->assertSame(-10_000, $reversal->quantity);
        $this->assertSame(-1_000, $reversal->total_cost);
        $this->assertSame($this->user->id, $reversal->created_by);
        $this->assertSame(0, $this->stock());

        $fresh = $original->fresh();
        $this->assertSame('inbound', $fresh->type);
        $this->assertSame(10_000, $fresh->quantity);
        $this->assertSame(1_000, $fresh->total_cost);
        $this->assertTrue($fresh->updated_at->equalTo($original->updated_at));
    }

    public function test_a_movement_can_be_reversed_only_once(): void
    {
        $original = $this->inbound(10_000);
        $url = '/produtos/'.$this->product->id.'/movimentos/'.$original->id.'/reverter';

        $this->actingAs($this->user)->post($url)->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post($url)->assertSessionHasErrors('reversal');

        $this->assertSame(1, StockMovement::query()->where('type', 'reversal')->count());
        $this->assertSame(0, $this->stock());
    }

    public function test_the_database_refuses_a_second_reversal_of_the_same_movement(): void
    {
        $original = $this->inbound(10_000);
        $attributes = [
            'product_id' => $this->product->id,
            'type' => 'reversal',
            'quantity' => -10_000,
            'reverses_movement_id' => $original->id,
            'created_by' => $this->user->id,
            'occurred_at' => now(),
        ];
        StockMovement::query()->create($attributes);

        $this->expectException(QueryException::class);
        StockMovement::query()->create($attributes);
    }

    public function test_a_movement_of_another_product_cannot_be_reversed_through_this_one(): void
    {
        $other = Product::factory()->create();
        $movement = StockMovement::query()->create([
            'product_id' => $other->id,
            'type' => 'inbound',
            'quantity' => 1_000,
            'created_by' => $this->user->id,
            'occurred_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->post('/produtos/'.$this->product->id.'/movimentos/'.$movement->id.'/reverter')
            ->assertNotFound();

        $this->assertSame(0, StockMovement::query()->where('type', 'reversal')->count());
    }

    public function test_the_page_marks_reversed_movements(): void
    {
        $original = $this->inbound(10_000);
        $this->actingAs($this->user)->post('/produtos/'.$this->product->id.'/movimentos/'.$original->id.'/reverter');

        $this->actingAs($this->user)
            ->get('/produtos/'.$this->product->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('movements.0.type', 'reversal')
                ->where('movements.0.reverses_movement_id', $original->id)
                ->where('movements.0.reversed', false)
                ->where('movements.1.reversed', true));
    }

    public function test_there_are_no_routes_to_edit_or_delete_a_movement(): void
    {
        $movement = $this->inbound(10_000);
        $url = '/produtos/'.$this->product->id.'/movimentos/'.$movement->id;

        $this->actingAs($this->user)->put($url, ['quantity' => '1'])->assertNotFound();
        $this->actingAs($this->user)->patch($url, ['quantity' => '1'])->assertNotFound();
        $this->actingAs($this->user)->delete($url)->assertNotFound();
    }
}
