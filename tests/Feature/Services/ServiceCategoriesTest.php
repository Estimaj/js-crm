<?php

namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $category = ServiceCategory::factory()->create();

        $this->get('/service-categories')->assertRedirect('/login');
        $this->post('/service-categories', ['name' => 'Cabelo'])->assertRedirect('/login');
        $this->put('/service-categories/'.$category->id, ['name' => 'Unhas'])->assertRedirect('/login');
    }

    public function test_it_lists_active_categories_by_name(): void
    {
        ServiceCategory::factory()->create(['name' => 'Unhas']);
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Antiga'])->delete();

        $this->actingAs($this->user)->get('/service-categories')
            ->assertInertia(fn (Assert $page) => $page
                ->component('service-categories/index')
                ->has('categories', 2)
                ->where('categories.0.name', 'Cabelo')
                ->where('categories.1.name', 'Unhas'));
    }

    public function test_it_counts_the_active_services_in_each_category(): void
    {
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        Service::factory()->count(2)->create(['service_category_id' => $hair->id]);
        Service::factory()->create(['service_category_id' => $hair->id])->delete();

        $this->actingAs($this->user)->get('/service-categories')
            ->assertInertia(fn (Assert $page) => $page
                ->where('categories.0.services_count', 2)
                ->where('categories.1.services_count', 0));
    }

    public function test_it_shows_an_empty_list_when_there_are_no_categories(): void
    {
        $this->actingAs($this->user)->get('/service-categories')
            ->assertInertia(fn (Assert $page) => $page->has('categories', 0));
    }

    public function test_it_creates_a_category(): void
    {
        $this->actingAs($this->user)->post('/service-categories', ['name' => '  Cabelo '])
            ->assertRedirect('/service-categories');

        $this->assertDatabaseHas('service_categories', ['name' => 'Cabelo']);
    }

    public function test_a_blank_name_is_refused_with_a_portuguese_message(): void
    {
        $this->actingAs($this->user)->post('/service-categories', ['name' => '   '])
            ->assertSessionHasErrors(['name' => 'Indique o nome da categoria.']);

        $this->assertDatabaseCount('service_categories', 0);
    }

    public function test_a_name_used_by_an_active_category_is_refused(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->post('/service-categories', ['name' => 'Cabelo'])
            ->assertSessionHasErrors(['name' => 'Já existe uma categoria com este nome.']);

        $this->assertDatabaseCount('service_categories', 1);
    }

    public function test_the_name_of_an_archived_category_can_be_used_again(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo'])->delete();

        $this->actingAs($this->user)->post('/service-categories', ['name' => 'Cabelo'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ServiceCategory::query()->where('name', 'Cabelo')->count());
    }

    public function test_it_renames_a_category(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, ['name' => 'Cabeleireiro'])
            ->assertRedirect('/service-categories');

        $this->assertSame('Cabeleireiro', $category->fresh()->name);
    }

    public function test_saving_a_category_with_its_own_name_is_allowed(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, ['name' => 'Cabelo'])
            ->assertSessionHasNoErrors();
    }

    public function test_renaming_to_the_name_of_another_active_category_is_refused(): void
    {
        ServiceCategory::factory()->create(['name' => 'Unhas']);
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, ['name' => 'Unhas'])
            ->assertSessionHasErrors(['name' => 'Já existe uma categoria com este nome.']);

        $this->assertSame('Cabelo', $category->fresh()->name);
    }

    public function test_renaming_to_the_name_of_an_archived_category_is_allowed(): void
    {
        ServiceCategory::factory()->create(['name' => 'Unhas'])->delete();
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, ['name' => 'Unhas'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Unhas', $category->fresh()->name);
    }

    public function test_renaming_with_a_blank_name_is_refused(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->put('/service-categories/'.$category->id, ['name' => ''])
            ->assertSessionHasErrors(['name' => 'Indique o nome da categoria.']);
    }
}
