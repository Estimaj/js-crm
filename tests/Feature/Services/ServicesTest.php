<?php

namespace Tests\Feature\Services;

use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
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

    private ?ServiceCategory $category = null;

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
        $this->category ??= ServiceCategory::factory()->create();

        return array_merge([
            'service_category_id' => $this->category->id,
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

    public function test_the_list_filters_by_category_and_lists_all_without_one(): void
    {
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        Service::factory()->create(['name' => 'Manicure', 'service_category_id' => $nails->id]);

        $this->actingAs($this->user)
            ->get('/services?category='.$hair->id)
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/index')
                ->has('services', 1)
                ->where('services.0.name', 'Corte')
                ->where('category', $hair->id)
                ->has('categories', 2));

        $this->actingAs($this->user)
            ->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 2)
                ->where('category', null));
    }

    public function test_the_name_search_finds_services_by_part_of_their_name_ignoring_case(): void
    {
        Service::factory()->create(['name' => 'Corte de Cabelo']);
        Service::factory()->create(['name' => 'Manicure']);

        $this->actingAs($this->user)
            ->get('/services?search=CABELO')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 1)
                ->where('services.0.name', 'Corte de Cabelo')
                ->where('search', 'CABELO'));

        $this->actingAs($this->user)
            ->get('/services?search=+nicu+')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 1)
                ->where('services.0.name', 'Manicure')
                ->where('search', 'nicu'));

        $this->actingAs($this->user)
            ->get('/services?search=zzz')
            ->assertInertia(fn (Assert $page) => $page->has('services', 0));

        $this->actingAs($this->user)
            ->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 2)
                ->where('search', ''));
    }

    public function test_the_name_search_treats_wildcards_as_plain_text(): void
    {
        Service::factory()->create(['name' => 'Corte 100% bio']);
        Service::factory()->create(['name' => 'Corte normal']);

        $this->actingAs($this->user)
            ->get('/services?search=100%25')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 1)
                ->where('services.0.name', 'Corte 100% bio'));

        $this->actingAs($this->user)
            ->get('/services?search=%25')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 1)
                ->where('services.0.name', 'Corte 100% bio'));
    }

    public function test_the_category_and_the_name_search_combine(): void
    {
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        Service::factory()->create(['name' => 'Corte de unhas', 'service_category_id' => $nails->id]);
        Service::factory()->create(['name' => 'Manicure', 'service_category_id' => $nails->id]);

        $this->actingAs($this->user)
            ->get('/services?category='.$nails->id.'&search=corte')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 1)
                ->where('services.0.name', 'Corte de unhas')
                ->where('category', $nails->id)
                ->where('search', 'corte'));

        $this->actingAs($this->user)
            ->get('/services?category='.$hair->id.'&search=manicure')
            ->assertInertia(fn (Assert $page) => $page->has('services', 0));
    }

    public function test_an_archived_category_in_the_address_shows_all_services(): void
    {
        $archived = ServiceCategory::factory()->create(['name' => 'Antiga']);
        $active = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        Service::factory()->create(['name' => 'Corte', 'service_category_id' => $archived->id]);
        Service::factory()->create(['name' => 'Brushing', 'service_category_id' => $active->id]);
        $archived->delete();

        $this->actingAs($this->user)
            ->get('/services?category='.$archived->id)
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 2)
                ->where('category', null));

        $this->actingAs($this->user)
            ->get('/services?category=9999')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 2)
                ->where('category', null));
    }

    public function test_the_list_is_sorted_by_service_name_with_or_without_filters(): void
    {
        $category = ServiceCategory::factory()->create();
        foreach (['Tinta', 'Brushing', 'Corte'] as $name) {
            Service::factory()->create(['name' => $name, 'service_category_id' => $category->id]);
        }

        $this->actingAs($this->user)
            ->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->where('services.0.name', 'Brushing')
                ->where('services.1.name', 'Corte')
                ->where('services.2.name', 'Tinta'));

        $this->actingAs($this->user)
            ->get('/services?category='.$category->id.'&search=r')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 2)
                ->where('services.0.name', 'Brushing')
                ->where('services.1.name', 'Corte'));
    }

    public function test_the_category_filter_offers_only_active_categories(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Antiga'])->delete();

        $this->actingAs($this->user)
            ->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 1)
                ->where('categories.0.name', 'Cabelo'));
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

    public function test_a_service_needs_an_active_category(): void
    {
        $archived = ServiceCategory::factory()->create();
        $archived->delete();

        $this->actingAs($this->user)->post('/services', $this->validInput(['service_category_id' => '']))
            ->assertSessionHasErrors('service_category_id');
        $this->actingAs($this->user)->post('/services', $this->validInput(['service_category_id' => 9999]))
            ->assertSessionHasErrors('service_category_id');
        $this->actingAs($this->user)->post('/services', $this->validInput(['service_category_id' => $archived->id]))
            ->assertSessionHasErrors('service_category_id');

        $this->assertSame(0, Service::query()->count());
    }

    public function test_the_form_offers_only_active_categories_and_none_when_there_are_none(): void
    {
        $this->actingAs($this->user)->get('/services/create')
            ->assertInertia(fn (Assert $page) => $page->has('categories', 0));

        ServiceCategory::factory()->create(['name' => 'Unhas']);
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Antiga'])->delete();

        $this->actingAs($this->user)->get('/services/create')
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 2)
                ->where('categories.0.name', 'Cabelo')
                ->where('categories.1.name', 'Unhas'));
    }

    public function test_editing_price_or_duration_leaves_the_category_alone(): void
    {
        $service = Service::factory()->create();
        $category = $service->service_category_id;

        $this->actingAs($this->user)->put('/services/'.$service->id, $this->validInput([
            'service_category_id' => $category,
            'duration_minutes' => '90',
            'price' => '40',
        ]))->assertRedirect('/services');

        $fresh = $service->fresh();
        $this->assertSame($category, $fresh->service_category_id);
        $this->assertSame(90, $fresh->duration_minutes);
        $this->assertSame(40_000, $fresh->price);
    }

    public function test_the_edit_form_shows_the_services_category(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)->get('/services/'.$service->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page->where('service.service_category_id', $service->service_category_id));
    }

    public function test_a_service_whose_category_is_archived_must_pick_an_active_one_to_save(): void
    {
        $service = Service::factory()->create();
        $archived = $service->category;
        $archived->delete();
        $active = ServiceCategory::factory()->create();

        $this->actingAs($this->user)->get('/services/'.$service->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 1)
                ->where('categories.0.id', $active->id));

        $this->actingAs($this->user)->put('/services/'.$service->id, $this->validInput([
            'service_category_id' => $archived->id,
            'name' => 'Renomeado',
        ]))->assertSessionHasErrors('service_category_id');
        $this->assertSame($archived->id, $service->fresh()->service_category_id);

        $this->actingAs($this->user)->put('/services/'.$service->id, $this->validInput([
            'service_category_id' => $active->id,
            'name' => 'Renomeado',
        ]))->assertSessionDoesntHaveErrors();
        $this->assertSame($active->id, $service->fresh()->service_category_id);
    }

    public function test_an_archived_service_keeps_its_category(): void
    {
        $service = Service::factory()->create();
        $category = $service->service_category_id;

        $this->actingAs($this->user)->delete('/services/'.$service->id);

        $this->assertSame($category, Service::withTrashed()->find($service->id)->service_category_id);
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

    public function test_a_service_is_created_with_a_trimmed_description_that_keeps_its_line_breaks(): void
    {
        $this->actingAs($this->user)->post('/services', $this->validInput([
            'description' => "  Primeira linha\nSegunda linha \n",
        ]))->assertRedirect('/services');

        $this->assertSame("Primeira linha\nSegunda linha", Service::query()->sole()->description);
    }

    public function test_the_description_is_optional_and_a_blank_one_is_stored_as_null(): void
    {
        $this->actingAs($this->user)->post('/services', $this->validInput())->assertRedirect('/services');
        $this->actingAs($this->user)->post('/services', $this->validInput(['description' => "  \n "]))->assertRedirect('/services');

        $this->assertSame([null, null], Service::query()->orderBy('id')->pluck('description')->all());
    }

    public function test_the_description_is_limited_to_5000_characters_not_bytes(): void
    {
        $this->actingAs($this->user)->post('/services', $this->validInput([
            'description' => str_repeat('ç', 5000),
        ]))->assertRedirect('/services');

        $this->actingAs($this->user)->post('/services', $this->validInput([
            'description' => str_repeat('a', 5001),
        ]))->assertSessionHasErrors('description');

        $this->assertSame(1, Service::query()->count());
    }

    public function test_a_service_is_updated_with_its_description_and_can_clear_it(): void
    {
        $service = Service::factory()->create(['description' => 'Antiga']);

        $this->actingAs($this->user)->put('/services/'.$service->id, $this->validInput([
            'description' => '  Nova descrição  ',
        ]))->assertRedirect('/services');
        $this->assertSame('Nova descrição', $service->fresh()->description);

        $this->actingAs($this->user)->put('/services/'.$service->id, $this->validInput([
            'description' => '',
        ]))->assertRedirect('/services');
        $this->assertNull($service->fresh()->description);
    }

    public function test_the_edit_form_shows_the_description(): void
    {
        $service = Service::factory()->create(['description' => "Linha um\nLinha dois"]);

        $this->actingAs($this->user)->get('/services/'.$service->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page->where('service.description', "Linha um\nLinha dois"));
    }
}
