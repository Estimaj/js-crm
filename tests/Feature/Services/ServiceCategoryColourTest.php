<?php

namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Support\CategoryPalette;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceCategoryColourTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /**
     * Rolls back the colour migration. Migrations added after it sit on top of it, so they are rolled back
     * too, counted by name: a plain `--step 1` would undo only the newest one.
     */
    private function rollBackColourMigration(): void
    {
        $newer = DB::table('migrations')
            ->where('migration', '>', '2026_12_18_100001_add_colours_to_service_categories_table')
            ->count();

        $this->artisan('migrate:rollback', ['--step' => $newer + 1])->assertSuccessful();
    }

    /** @return array{background_colour: string, text_colour: string} */
    private function colourOf(ServiceCategory $category): array
    {
        $stored = ServiceCategory::withTrashed()->findOrFail($category->id);

        return ['background_colour' => $stored->background_colour, 'text_colour' => $stored->text_colour];
    }

    /** @return array{background_colour: string, text_colour: string} */
    private function paletteColour(int $order): array
    {
        $colour = CategoryPalette::colours()[$order - 1];

        return ['background_colour' => $colour['background'], 'text_colour' => $colour['text']];
    }

    public function test_categories_created_on_the_form_take_the_first_colours_in_palette_order(): void
    {
        foreach (['Cabelo', 'Unhas', 'Pestanas'] as $name) {
            $this->actingAs($this->user)->post('/service-categories', ['name' => $name])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame($this->paletteColour(1), $this->colourOf(ServiceCategory::where('name', 'Cabelo')->firstOrFail()));
        $this->assertSame($this->paletteColour(2), $this->colourOf(ServiceCategory::where('name', 'Unhas')->firstOrFail()));
        $this->assertSame($this->paletteColour(3), $this->colourOf(ServiceCategory::where('name', 'Pestanas')->firstOrFail()));
    }

    public function test_a_category_made_by_the_factory_has_a_colour(): void
    {
        $first = ServiceCategory::factory()->create();
        $second = ServiceCategory::factory()->create();

        $this->assertSame($this->paletteColour(1), $this->colourOf($first));
        $this->assertSame($this->paletteColour(2), $this->colourOf($second));
    }

    public function test_a_colour_set_on_purpose_is_kept(): void
    {
        $category = ServiceCategory::factory()->create($this->paletteColour(7));

        $this->assertSame($this->paletteColour(7), $this->colourOf($category));
    }

    public function test_the_forty_first_category_takes_the_least_used_colour_and_ties_go_to_the_earlier_one(): void
    {
        ServiceCategory::factory()->count(40)->create();
        $this->assertSame(40, ServiceCategory::query()->distinct()->count('background_colour'));

        $fortyFirst = ServiceCategory::factory()->create();
        $this->assertSame($this->paletteColour(1), $this->colourOf($fortyFirst));

        $fortySecond = ServiceCategory::factory()->create();
        $this->assertSame($this->paletteColour(2), $this->colourOf($fortySecond));
    }

    public function test_the_least_used_colour_is_taken_even_when_it_is_late_in_the_palette(): void
    {
        $categories = ServiceCategory::factory()->count(40)->create();
        // Colour 40 is left to a single category; every other colour gets a second one.
        foreach (range(1, 39) as $order) {
            ServiceCategory::factory()->create($this->paletteColour($order));
        }

        $next = ServiceCategory::factory()->create();

        $this->assertCount(40, $categories);
        $this->assertSame($this->paletteColour(40), $this->colourOf($next));
    }

    public function test_archived_category_colour_counts_as_used(): void
    {
        $archived = ServiceCategory::factory()->create(['name' => 'Antiga']);
        $archived->delete();

        $next = ServiceCategory::factory()->create(['name' => 'Nova']);

        $this->assertSame($this->paletteColour(1), $this->colourOf($archived));
        $this->assertSame($this->paletteColour(2), $this->colourOf($next));
    }

    public function test_renaming_keeps_the_colour(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Unhas']);
        $before = $this->colourOf($category);

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, ['name' => 'Cabelos'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Cabelos', $category->fresh()->name);
        $this->assertSame($before, $this->colourOf($category));
    }

    public function test_restoring_keeps_the_colour(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $before = $this->colourOf($category);
        $category->delete();
        ServiceCategory::factory()->create(['name' => 'Unhas']);

        $this->actingAs($this->user)->post('/service-categories/'.$category->id.'/restore')
            ->assertSessionHasNoErrors();

        $this->assertNull($category->fresh()->deleted_at);
        $this->assertSame($before, $this->colourOf($category));
    }

    public function test_a_request_cannot_choose_or_change_a_colour(): void
    {
        $this->actingAs($this->user)->post('/service-categories', [
            'name' => 'Cabelo',
            'background_colour' => '#000000',
            'text_colour' => '#ffffff',
        ])->assertSessionHasNoErrors();

        $category = ServiceCategory::where('name', 'Cabelo')->firstOrFail();
        $this->assertSame($this->paletteColour(1), $this->colourOf($category));

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, [
            'name' => 'Cabelo',
            'background_colour' => '#000000',
            'text_colour' => '#ffffff',
        ]);

        $this->assertSame($this->paletteColour(1), $this->colourOf($category));
    }

    public function test_services_page_sends_each_row_its_category_name_and_colours(): void
    {
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        Service::factory()->create(['name' => 'Manicure', 'service_category_id' => $nails->id]);

        $first = CategoryPalette::colours()[0];
        $second = CategoryPalette::colours()[1];

        $this->actingAs($this->user)->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 2)
                ->where('services.0.name', 'Corte')
                ->where('services.0.category_name', 'Cabelo')
                ->where('services.0.category_background', $first['background'])
                ->where('services.0.category_text', $first['text'])
                ->where('services.1.name', 'Manicure')
                ->where('services.1.category_name', 'Unhas')
                ->where('services.1.category_background', $second['background'])
                ->where('services.1.category_text', $second['text']));
    }

    public function test_service_in_archived_category_keeps_its_category_name_and_colours(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Antiga']);
        Service::factory()->create(['service_category_id' => $category->id]);
        $category->delete();

        $first = CategoryPalette::colours()[0];

        $this->actingAs($this->user)->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->where('services.0.category_name', 'Antiga')
                ->where('services.0.category_background', $first['background'])
                ->where('services.0.category_text', $first['text']));
    }

    public function test_the_services_page_keeps_the_colours_stored_when_the_palette_would_give_another(): void
    {
        $category = ServiceCategory::factory()->create($this->paletteColour(9));
        Service::factory()->create(['service_category_id' => $category->id]);

        $this->actingAs($this->user)->get('/services')
            ->assertInertia(fn (Assert $page) => $page
                ->where('services.0.category_background', CategoryPalette::colours()[8]['background']));
    }

    public function test_the_migration_colours_existing_categories_in_creation_order_archived_ones_included(): void
    {
        $this->rollBackColourMigration();

        // The old layout: categories with no colour columns. The second one is archived, and ids are not in name order.
        $now = now();
        foreach ([[3, 'Cabelo', null], [5, 'Antiga', $now], [9, 'Unhas', null]] as [$id, $name, $deletedAt]) {
            DB::table('service_categories')->insert([
                'id' => $id, 'name' => $name, 'deleted_at' => $deletedAt, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $this->artisan('migrate')->assertSuccessful();

        foreach ([3 => 1, 5 => 2, 9 => 3] as $id => $order) {
            $colour = CategoryPalette::colours()[$order - 1];
            $row = DB::table('service_categories')->find($id);

            $this->assertSame($colour['background'], $row->background_colour);
            $this->assertSame($colour['text'], $row->text_colour);
        }
    }

    public function test_the_migration_reuses_the_least_used_colour_after_forty_categories(): void
    {
        $this->rollBackColourMigration();

        $now = now();
        foreach (range(1, 42) as $id) {
            DB::table('service_categories')->insert(['id' => $id, 'name' => 'Categoria '.$id, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(CategoryPalette::colours()[0]['background'], DB::table('service_categories')->find(41)->background_colour);
        $this->assertSame(CategoryPalette::colours()[1]['background'], DB::table('service_categories')->find(42)->background_colour);
    }

    public function test_both_colour_columns_are_required_once_the_migration_has_run(): void
    {
        $this->expectException(QueryException::class);

        DB::table('service_categories')->insert([
            'name' => 'Sem cor', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
