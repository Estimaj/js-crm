<?php

namespace Tests\Feature\Services;

use App\Models\Appointment;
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
        $this->delete('/service-categories/'.$category->id)->assertRedirect('/login');
        $this->post('/service-categories/'.$category->id.'/restore')->assertRedirect('/login');
        $this->post('/service-categories/'.$category->id.'/replace', ['target_id' => $category->id])->assertRedirect('/login');
    }

    public function test_it_lists_active_categories_by_name_then_archived_ones(): void
    {
        ServiceCategory::factory()->create(['name' => 'Unhas']);
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Antiga'])->delete();

        $this->actingAs($this->user)->get('/service-categories')
            ->assertInertia(fn (Assert $page) => $page
                ->component('service-categories/index')
                ->has('categories', 3)
                ->where('categories.0.name', 'Cabelo')
                ->where('categories.0.archived', false)
                ->where('categories.1.name', 'Unhas')
                ->where('categories.2.name', 'Antiga')
                ->where('categories.2.archived', true));
    }

    public function test_archiving_removes_the_category_from_the_service_form_select(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Unhas']);

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id)
            ->assertRedirect('/service-categories');

        $this->actingAs($this->user)->get('/services/create')
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 1)
                ->where('categories.0.name', 'Unhas'));
    }

    public function test_archiving_keeps_the_category_on_its_services_and_appointments(): void
    {
        $category = ServiceCategory::factory()->create();
        $service = Service::factory()->create(['service_category_id' => $category->id]);
        $appointment = Appointment::factory()->create([
            'service_id' => $service->id,
            'service_category_id' => $category->id,
        ]);

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id);

        $this->assertNotNull(ServiceCategory::withTrashed()->find($category->id)->deleted_at);
        $this->assertSame($category->id, $service->fresh()->service_category_id);
        $this->assertSame($category->id, $appointment->fresh()->service_category_id);
    }

    public function test_deleting_an_unused_category_removes_it_outright(): void
    {
        $category = ServiceCategory::factory()->create();

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id)
            ->assertRedirect('/service-categories')
            ->assertSessionHas('notice', 'Categoria eliminada.');

        $this->assertNull(ServiceCategory::withTrashed()->find($category->id));
    }

    public function test_deleting_a_category_used_by_a_service_archives_it_and_says_so(): void
    {
        $category = ServiceCategory::factory()->create();
        Service::factory()->create(['service_category_id' => $category->id]);

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id)
            ->assertSessionHas('notice', 'A categoria já foi usada, por isso foi arquivada em vez de eliminada.');

        $this->assertTrue(ServiceCategory::withTrashed()->findOrFail($category->id)->trashed());
    }

    public function test_a_category_used_only_by_an_archived_service_counts_as_used(): void
    {
        $category = ServiceCategory::factory()->create();
        Service::factory()->create(['service_category_id' => $category->id])->delete();

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id);

        $this->assertTrue(ServiceCategory::withTrashed()->findOrFail($category->id)->trashed());
    }

    public function test_a_category_used_only_by_a_non_completed_appointment_counts_as_used(): void
    {
        $category = ServiceCategory::factory()->create();
        $other = ServiceCategory::factory()->create();
        $service = Service::factory()->create(['service_category_id' => $other->id]);
        Appointment::factory()->create([
            'service_id' => $service->id,
            'service_category_id' => $category->id,
            'status' => 'cancelled',
        ]);

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id);

        $this->assertTrue(ServiceCategory::withTrashed()->findOrFail($category->id)->trashed());
    }

    public function test_a_category_used_only_by_a_soft_deleted_appointment_counts_as_used(): void
    {
        $category = ServiceCategory::factory()->create();
        $other = ServiceCategory::factory()->create();
        $service = Service::factory()->create(['service_category_id' => $other->id]);
        Appointment::factory()->create([
            'service_id' => $service->id,
            'service_category_id' => $category->id,
        ])->delete();

        $this->actingAs($this->user)->delete('/service-categories/'.$category->id)
            ->assertSessionHas('notice', 'A categoria já foi usada, por isso foi arquivada em vez de eliminada.');

        $this->assertTrue(ServiceCategory::withTrashed()->findOrFail($category->id)->trashed());
    }

    public function test_restoring_returns_the_category_to_the_list_and_the_select(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $category->delete();

        $this->actingAs($this->user)->post('/service-categories/'.$category->id.'/restore')
            ->assertRedirect('/service-categories');

        $this->assertNull($category->fresh()->deleted_at);
        $this->actingAs($this->user)->get('/service-categories')
            ->assertInertia(fn (Assert $page) => $page->where('categories.0.archived', false));
        $this->actingAs($this->user)->get('/services/create')
            ->assertInertia(fn (Assert $page) => $page->has('categories', 1));
    }

    public function test_restoring_is_refused_when_an_active_category_has_the_same_name(): void
    {
        $archived = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $archived->delete();
        ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $this->actingAs($this->user)->post('/service-categories/'.$archived->id.'/restore')
            ->assertSessionHasErrors(['name' => 'Já existe uma categoria com este nome.']);

        $this->assertNotNull(ServiceCategory::withTrashed()->find($archived->id)->deleted_at);
    }

    public function test_replace_moves_every_service_including_archived_ones_and_reports_the_count(): void
    {
        $source = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $target = ServiceCategory::factory()->create(['name' => 'Unhas']);
        $active = Service::factory()->create(['service_category_id' => $source->id]);
        $archived = Service::factory()->create(['service_category_id' => $source->id]);
        $archived->delete();
        $other = Service::factory()->create(['service_category_id' => $target->id]);

        $this->actingAs($this->user)->post('/service-categories/'.$source->id.'/replace', ['target_id' => $target->id])
            ->assertRedirect('/service-categories')
            ->assertSessionHas('notice', '2 serviços movidos para "Unhas".');

        $this->assertSame($target->id, $active->fresh()->service_category_id);
        $this->assertSame($target->id, Service::withTrashed()->find($archived->id)->service_category_id);
        $this->assertSame($target->id, $other->fresh()->service_category_id);
        $this->assertNull($source->fresh()->deleted_at);
    }

    public function test_replace_leaves_appointments_with_the_category_they_were_booked_with(): void
    {
        $source = ServiceCategory::factory()->create();
        $target = ServiceCategory::factory()->create();
        $service = Service::factory()->create(['service_category_id' => $source->id]);
        $appointment = Appointment::factory()->create(['service_id' => $service->id]);

        $this->actingAs($this->user)->post('/service-categories/'.$source->id.'/replace', ['target_id' => $target->id]);

        $this->assertSame($source->id, $appointment->fresh()->service_category_id);
    }

    public function test_replace_reports_zero_and_keeps_an_empty_source(): void
    {
        $source = ServiceCategory::factory()->create();
        $target = ServiceCategory::factory()->create(['name' => 'Unhas']);

        $this->actingAs($this->user)->post('/service-categories/'.$source->id.'/replace', ['target_id' => $target->id])
            ->assertSessionHas('notice', '0 serviços movidos para "Unhas".');

        $this->assertNotNull(ServiceCategory::find($source->id));
    }

    public function test_replace_refuses_an_archived_missing_or_same_target_and_moves_nothing(): void
    {
        $source = ServiceCategory::factory()->create();
        $archivedTarget = ServiceCategory::factory()->create();
        $archivedTarget->delete();
        $service = Service::factory()->create(['service_category_id' => $source->id]);

        foreach ([$archivedTarget->id, 999999, $source->id, null] as $targetId) {
            $this->actingAs($this->user)->post('/service-categories/'.$source->id.'/replace', ['target_id' => $targetId])
                ->assertSessionHasErrors('target_id');
        }

        $this->assertSame($source->id, $service->fresh()->service_category_id);
    }

    public function test_replace_is_all_or_nothing(): void
    {
        $source = ServiceCategory::factory()->create();
        $target = ServiceCategory::factory()->create();
        Service::factory()->count(2)->create(['service_category_id' => $source->id]);

        $calls = 0;
        Service::updating(function () use (&$calls) {
            if (++$calls === 2) {
                throw new \RuntimeException('boom');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->user)->post('/service-categories/'.$source->id.'/replace', ['target_id' => $target->id]);
            $this->fail('Expected the move to fail part-way.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(2, Service::where('service_category_id', $source->id)->count());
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
