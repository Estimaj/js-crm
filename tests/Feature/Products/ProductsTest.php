<?php

namespace Tests\Feature\Products;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_old_portuguese_addresses_return_404_without_redirect(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->user)->get('/produtos')->assertNotFound();
        $this->actingAs($this->user)->get("/produtos/{$product->id}")->assertNotFound();
        $this->actingAs($this->user)->post("/produtos/{$product->id}/movimentos")->assertNotFound();
        $this->actingAs($this->user)->post("/produtos/{$product->id}/movimentos/1/reverter")->assertNotFound();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Coloração 6.0',
            'unit' => 'ml',
            'content_quantity' => '60',
            'total_cost' => '6,00',
            'minimum_quantity' => '120',
        ], $overrides);
    }

    private function move(Product $product, int $quantity, string $type = 'adjustment'): void
    {
        StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $quantity,
            'created_by' => $this->user->id,
            'occurred_at' => now(),
        ]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $product = Product::factory()->create();

        $this->get('/products')->assertRedirect('/login');
        $this->get('/products/create')->assertRedirect('/login');
        $this->post('/products', $this->validInput())->assertRedirect('/login');
        $this->get('/products/'.$product->id.'/edit')->assertRedirect('/login');
        $this->put('/products/'.$product->id, $this->validInput())->assertRedirect('/login');
        $this->delete('/products/'.$product->id)->assertRedirect('/login');
    }

    public function test_a_staff_member_can_create_a_product(): void
    {
        $this->actingAs($this->user)
            ->post('/products', $this->validInput())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/products');

        $product = Product::query()->sole();
        $this->assertSame('Coloração 6.0', $product->name);
        $this->assertSame('ml', $product->unit);
        $this->assertSame(60_000, $product->content_quantity);
        $this->assertSame(6_000, $product->total_cost);
        $this->assertSame(120_000, $product->minimum_quantity);
    }

    public function test_the_minimum_quantity_is_optional_and_defaults_to_zero(): void
    {
        $this->actingAs($this->user)
            ->post('/products', $this->validInput(['minimum_quantity' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Product::query()->sole()->minimum_quantity);
    }

    public function test_the_create_page_renders_the_form(): void
    {
        $this->actingAs($this->user)
            ->get('/products/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/form')
                ->where('product', null)
            );
    }

    public function test_the_edit_page_shows_the_product_as_typed_values(): void
    {
        $product = Product::factory()->create([
            'name' => 'Champô',
            'unit' => 'g',
            'content_quantity' => 500_500,
            'total_cost' => 12_500,
            'minimum_quantity' => 0,
        ]);

        $this->actingAs($this->user)
            ->get('/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/form')
                ->where('product.name', 'Champô')
                ->where('product.unit', 'g')
                ->where('product.content_quantity', '500,5')
                ->where('product.total_cost', '12,50')
                ->where('product.minimum_quantity', '0')
            );
    }

    public function test_a_staff_member_can_edit_a_product(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->user)
            ->put('/products/'.$product->id, $this->validInput(['name' => 'Novo nome', 'unit' => 'g', 'total_cost' => '3.5']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/products');

        $product->refresh();
        $this->assertSame('Novo nome', $product->name);
        $this->assertSame('g', $product->unit);
        $this->assertSame(3_500, $product->total_cost);
    }

    /** @param  array<string, string>  $overrides */
    #[DataProvider('invalidInputs')]
    public function test_invalid_products_are_rejected(array $overrides, string $errorField): void
    {
        $this->actingAs($this->user)
            ->from('/products/create')
            ->post('/products', $this->validInput($overrides))
            ->assertSessionHasErrors($errorField)
            ->assertRedirect('/products/create');

        $this->assertSame(0, Product::query()->count());
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function invalidInputs(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name'],
            'unknown unit' => [['unit' => 'kg'], 'unit'],
            'missing unit' => [['unit' => ''], 'unit'],
            'zero package content' => [['content_quantity' => '0'], 'content_quantity'],
            'text package content' => [['content_quantity' => 'abc'], 'content_quantity'],
            'negative package cost' => [['total_cost' => '-1'], 'total_cost'],
            'missing package cost' => [['total_cost' => ''], 'total_cost'],
            'too many decimals' => [['total_cost' => '1,2345'], 'total_cost'],
            'negative minimum' => [['minimum_quantity' => '-1'], 'minimum_quantity'],
        ];
    }

    public function test_invalid_edits_leave_the_product_unchanged(): void
    {
        $product = Product::factory()->create(['name' => 'Original']);

        $this->actingAs($this->user)
            ->put('/products/'.$product->id, $this->validInput(['name' => '']))
            ->assertSessionHasErrors('name');

        $this->assertSame('Original', $product->refresh()->name);
    }

    public function test_cost_per_unit_is_package_cost_divided_by_package_content(): void
    {
        // 6 € for 6 ml is 1,000 € per ml (ADR 0002).
        $product = Product::factory()->create(['unit' => 'ml', 'content_quantity' => 6_000, 'total_cost' => 6_000]);
        $this->assertSame(1_000, $product->cost_per_unit);

        // 6 € for 60 ml is 0,1 € per ml.
        $product = Product::factory()->create(['content_quantity' => 60_000, 'total_cost' => 6_000]);
        $this->assertSame(100, $product->cost_per_unit);

        // 1 € for 3 g is 0,333 € per g, rounded to thousandths.
        $product = Product::factory()->create(['content_quantity' => 3_000, 'total_cost' => 1_000]);
        $this->assertSame(333, $product->cost_per_unit);
    }

    public function test_the_list_shows_cost_per_unit_and_current_stock(): void
    {
        $product = Product::factory()->create([
            'name' => 'Coloração',
            'unit' => 'ml',
            'content_quantity' => 60_000,
            'total_cost' => 6_000,
            'minimum_quantity' => 10_000,
        ]);
        $this->move($product, 100_000, 'inbound');
        $this->move($product, -30_000, 'outbound');
        $this->move($product, 5_000);

        $this->actingAs($this->user)
            ->get('/products')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/index')
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Coloração')
                ->where('products.data.0.cost_per_unit', "0,10\u{00A0}€/ml")
                ->where('products.data.0.stock', "75\u{00A0}ml")
                ->where('products.data.0.minimum_quantity', "10\u{00A0}ml")
                ->where('products.data.0.low_stock', false)
            );
    }

    public function test_a_product_without_movements_has_zero_stock(): void
    {
        Product::factory()->create(['unit' => 'g']);

        $this->actingAs($this->user)
            ->get('/products')
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.stock', "0\u{00A0}g")
            );
    }

    public function test_stock_below_the_minimum_is_flagged_as_low(): void
    {
        $low = Product::factory()->create(['name' => 'Baixo', 'minimum_quantity' => 50_000]);
        $this->move($low, 49_999);
        $enough = Product::factory()->create(['name' => 'Suficiente', 'minimum_quantity' => 50_000]);
        $this->move($enough, 50_000);
        Product::factory()->create(['name' => 'Sem movimentos', 'minimum_quantity' => 1_000]);
        Product::factory()->create(['name' => 'Sem mínimo', 'minimum_quantity' => 0]);

        $this->actingAs($this->user)
            ->get('/products')
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data', fn ($products) => collect($products)->pluck('low_stock', 'name')->all() == [
                    'Baixo' => true,
                    'Sem mínimo' => false,
                    'Sem movimentos' => true,
                    'Suficiente' => false,
                ])
            );
    }

    public function test_the_list_is_sorted_by_name(): void
    {
        Product::factory()->create(['name' => 'Zinco']);
        Product::factory()->create(['name' => 'Amoníaco']);

        $this->actingAs($this->user)
            ->get('/products')
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.name', 'Amoníaco')
                ->where('products.data.1.name', 'Zinco')
            );
    }

    public function test_search_filters_the_list_by_name(): void
    {
        Product::factory()->create(['name' => 'Champô hidratante']);
        Product::factory()->create(['name' => 'Coloração 6.0']);
        Product::factory()->create(['name' => 'Condicionador']);

        $this->actingAs($this->user)
            ->get('/products?search=champ')
            ->assertInertia(fn (Assert $page) => $page
                ->where('search', 'champ')
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Champô hidratante')
            );
    }

    public function test_search_treats_wildcards_literally(): void
    {
        Product::factory()->create(['name' => 'Desconto 100%']);
        Product::factory()->create(['name' => 'Outro']);

        $this->actingAs($this->user)
            ->get('/products?search=%25')
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Desconto 100%')
            );
    }

    public function test_archiving_removes_the_product_from_the_list_but_keeps_its_history(): void
    {
        $product = Product::factory()->create();
        $this->move($product, 5_000, 'inbound');

        $this->actingAs($this->user)
            ->delete('/products/'.$product->id)
            ->assertRedirect('/products');

        $this->get('/products')->assertInertia(fn (Assert $page) => $page->has('products.data', 0));
        $this->assertSoftDeleted($product);
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)->count());
    }

    public function test_an_archived_product_cannot_be_edited(): void
    {
        $product = Product::factory()->create();
        $product->delete();

        $this->actingAs($this->user)->get('/products/'.$product->id.'/edit')->assertNotFound();
        $this->put('/products/'.$product->id, $this->validInput())->assertNotFound();
    }
}
