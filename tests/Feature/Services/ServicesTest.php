<?php

namespace Tests\Feature\Services;

use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServicesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Corte',
            'duration_minutes' => '45',
            'price' => '25,50',
            'uses_colour_formula' => false,
            'products' => [],
        ], $overrides);
    }

    public function test_old_portuguese_addresses_return_404_without_redirect(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)->get('/servicos')->assertNotFound();
        $this->actingAs($this->user)->get('/servicos/create')->assertNotFound();
        $this->actingAs($this->user)->get('/servicos/'.$service->id.'/edit')->assertNotFound();
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $service = Service::factory()->create();

        $this->get('/services')->assertRedirect('/login');
        $this->get('/services/create')->assertRedirect('/login');
        $this->post('/services', $this->validInput())->assertRedirect('/login');
        $this->get('/services/'.$service->id.'/edit')->assertRedirect('/login');
        $this->put('/services/'.$service->id, $this->validInput())->assertRedirect('/login');
        $this->delete('/services/'.$service->id)->assertRedirect('/login');
    }

    public function test_a_service_is_created_with_its_products(): void
    {
        $colour = Product::factory()->create();
        $shampoo = Product::factory()->create();

        $this->actingAs($this->user)->post('/services', $this->validInput([
            'uses_colour_formula' => true,
            'products' => [
                ['product_id' => $colour->id, 'quantity' => '30,5'],
                ['product_id' => $shampoo->id, 'quantity' => '10'],
            ],
        ]))->assertRedirect('/services');

        $service = Service::query()->sole();
        $this->assertSame('Corte', $service->name);
        $this->assertSame(45, $service->duration_minutes);
        $this->assertSame(25_500, $service->price);
        $this->assertTrue($service->uses_colour_formula);
        $this->assertSame(
            [30_500, 10_000],
            $service->serviceProducts()->orderBy('id')->pluck('quantity')->all(),
        );
    }

    public function test_the_list_shows_cost_and_margin_without_archived_services(): void
    {
        Setting::current()->update(['hourly_rate' => 12_000]); // 12 €/h
        // 100 ml for 10 € is 0,10 €/ml, so 30 ml cost 3 €.
        $product = Product::factory()->create();
        $service = Service::factory()->create(['name' => 'Cor', 'duration_minutes' => 90, 'price' => 40_000]);
        $service->serviceProducts()->create(['product_id' => $product->id, 'quantity' => 30_000]);
        Service::factory()->create(['name' => 'Arquivado'])->delete();

        $this->actingAs($this->user)
            ->get('/services')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/index')
                ->has('services', 1)
                ->where('services.0.name', 'Cor')
                ->where('services.0.duration', '1h 30min')
                // 3 € of Products + 1,5 h × 12 € = 21 €; margin 40 − 21 = 19 €, 47,5% of the price.
                ->where('services.0.cost', "21,00\u{00A0}€")
                ->where('services.0.margin_percent', 48)
                ->where('services.0.price', "40,00\u{00A0}€"));
    }

    public function test_a_service_costing_more_than_its_price_has_a_negative_margin(): void
    {
        Setting::current()->update(['hourly_rate' => 30_000]);
        Service::factory()->create(['duration_minutes' => 60, 'price' => 10_000]);

        $this->actingAs($this->user)
            ->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                // Cost 30 €, price 10 €: a margin of −20 € is −200% of the price.
                ->where('services.0.margin_percent', -200));
    }

    public function test_a_free_service_has_no_margin_percentage(): void
    {
        Service::factory()->create(['price' => 0]);

        $this->actingAs($this->user)
            ->get('/services')
            ->assertInertia(fn (Assert $page) => $page->where('services.0.margin_percent', null));
    }

    public function test_cost_and_margin_are_calculated_not_stored(): void
    {
        $this->assertFalse(Schema::hasColumn('services', 'cost'));
        $this->assertFalse(Schema::hasColumn('services', 'margin'));

        $product = Product::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60, 'price' => 10_000]);
        $service->serviceProducts()->create(['product_id' => $product->id, 'quantity' => 10_000]);

        $this->actingAs($this->user)->get('/services')
            ->assertInertia(fn (Assert $page) => $page->where('services.0.cost', "1,00\u{00A0}€"));

        // Changing the Hourly rate changes the cost with no write to the Service.
        Setting::current()->update(['hourly_rate' => 6_000]);

        $this->actingAs($this->user)->get('/services')
            ->assertInertia(fn (Assert $page) => $page->where('services.0.cost', "7,00\u{00A0}€"));
    }

    public function test_the_cost_rounds_half_up(): void
    {
        // 1 € for 3 ml is 0,333 €/ml (333 thousandths); 1 ml costs 333.
        $product = Product::factory()->create(['content_quantity' => 3_000, 'total_cost' => 1_000]);
        $this->assertSame(333, Service::productsCost(1_000, $product->cost_per_unit));
        $this->assertSame(167, Service::productsCost(500, $product->cost_per_unit));
        // 1 minute at 10 €/h is 166,67 thousandths.
        $this->assertSame(167, Service::labourCost(1, 10_000));
    }

    public function test_the_editor_gets_the_hourly_rate_and_each_products_cost_per_unit(): void
    {
        Setting::current()->update(['hourly_rate' => 12_000]);
        $product = Product::factory()->create(['name' => 'Cor']);
        Product::factory()->create()->delete();
        $service = Service::factory()->create();
        $service->serviceProducts()->create(['product_id' => $product->id, 'quantity' => 30_500]);

        $this->actingAs($this->user)->get('/services/create')
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/form')
                ->where('service', null)
                ->where('hourly_rate', 12_000)
                ->has('products', 1)
                ->where('products.0.cost_per_unit', 100));

        $this->actingAs($this->user)->get('/services/'.$service->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page
                ->where('service.name', $service->name)
                ->where('service.price', '30,00')
                ->where('service.products.0.product_id', $product->id)
                ->where('service.products.0.quantity', '30,5'));
    }

    public function test_a_service_is_updated_and_its_products_replaced(): void
    {
        $old = Product::factory()->create();
        $new = Product::factory()->create();
        $service = Service::factory()->create();
        $service->serviceProducts()->create(['product_id' => $old->id, 'quantity' => 1_000]);

        $this->actingAs($this->user)->put('/services/'.$service->id, $this->validInput([
            'name' => 'Brushing',
            'products' => [['product_id' => $new->id, 'quantity' => '2']],
        ]))->assertRedirect('/services');

        $this->assertSame('Brushing', $service->fresh()->name);
        $line = $service->serviceProducts()->sole();
        $this->assertSame($new->id, $line->product_id);
        $this->assertSame(2_000, $line->quantity);
    }

    public function test_a_service_keeps_an_archived_product_it_already_uses(): void
    {
        $product = Product::factory()->create();
        $service = Service::factory()->create();
        $service->serviceProducts()->create(['product_id' => $product->id, 'quantity' => 10_000]);
        $product->delete();

        $payload = $this->validInput(['products' => [['product_id' => $product->id, 'quantity' => '12']]]);

        $this->actingAs($this->user)->get('/services/'.$service->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page->has('products', 1));
        $this->actingAs($this->user)->get('/services')->assertOk();
        $this->actingAs($this->user)->put('/services/'.$service->id, $payload)->assertSessionDoesntHaveErrors();
        $this->assertSame(12_000, $service->serviceProducts()->sole()->quantity);

        // A new Service cannot pick it.
        $this->actingAs($this->user)->post('/services', $payload)->assertSessionHasErrors('products.0.product_id');
    }

    public function test_archiving_removes_the_service_from_the_list_but_keeps_it(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)->delete('/services/'.$service->id)->assertRedirect('/services');

        $this->assertSoftDeleted($service);
        $this->actingAs($this->user)->get('/services')->assertInertia(fn (Assert $page) => $page->has('services', 0));
        $this->actingAs($this->user)->get('/services/'.$service->id.'/edit')->assertNotFound();
    }

    public function test_the_input_is_validated(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->user)->post('/services', $this->validInput([
            'name' => '',
            'duration_minutes' => '0',
            'price' => 'abc',
        ]))->assertSessionHasErrors(['name', 'duration_minutes', 'price']);

        $this->actingAs($this->user)->post('/services', $this->validInput(['duration_minutes' => '1,5']))
            ->assertSessionHasErrors('duration_minutes');

        $this->actingAs($this->user)->post('/services', $this->validInput(['products' => [
            ['product_id' => 9999, 'quantity' => '0'],
        ]]))->assertSessionHasErrors(['products.0.product_id', 'products.0.quantity']);

        $this->actingAs($this->user)->post('/services', $this->validInput(['products' => [
            ['product_id' => $product->id, 'quantity' => 'abc'],
        ]]))->assertSessionHasErrors('products.0.quantity');

        $this->actingAs($this->user)->post('/services', $this->validInput(['products' => [
            ['product_id' => $product->id, 'quantity' => '1'],
            ['product_id' => $product->id, 'quantity' => '2'],
        ]]))->assertSessionHasErrors('products.1.product_id');

        $this->assertSame(0, Service::query()->count());
    }
}
