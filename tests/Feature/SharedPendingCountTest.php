<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedPendingCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
    }

    public function test_it_counts_only_my_pending_appointments_of_any_date(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        Appointment::factory()->for($me)->create(['starts_at' => '2026-11-01 10:00:00', 'ends_at' => '2026-11-01 11:00:00']);
        Appointment::factory()->for($me)->create(['starts_at' => '2026-11-23 10:00:00']);
        Appointment::factory()->for($me)->create(['starts_at' => '2026-12-10 10:00:00', 'ends_at' => '2026-12-10 11:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'confirmed']);
        Appointment::factory()->for($me)->create(['status' => 'completed']);
        Appointment::factory()->for($me)->create(['status' => 'cancelled']);
        Appointment::factory()->for($other)->create();

        $this->actingAs($me)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('pendingCount', 3));
    }

    public function test_it_is_zero_when_nothing_is_pending(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('pendingCount', 0));
    }
}
