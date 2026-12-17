<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TimeBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GreyTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_an_empty_tuesday_is_grey_before_opening_over_lunch_and_after_closing(): void
    {
        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-24')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('appointments', 0)
                ->has('grey_ranges', 1)
                ->where('grey_ranges.2026-11-24', [
                    ['start' => 0, 'end' => 9 * 60],
                    ['start' => 12 * 60, 'end' => 13 * 60],
                    ['start' => 19 * 60, 'end' => 24 * 60],
                ]));
    }

    public function test_a_closed_sunday_is_grey_all_day(): void
    {
        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-29')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('grey_ranges.2026-11-29', [['start' => 0, 'end' => 24 * 60]]));
    }

    public function test_the_week_view_has_the_ranges_for_each_of_its_seven_days(): void
    {
        $open = [
            ['start' => 0, 'end' => 9 * 60],
            ['start' => 12 * 60, 'end' => 13 * 60],
            ['start' => 19 * 60, 'end' => 24 * 60],
        ];
        $closed = [['start' => 0, 'end' => 24 * 60]];

        $this->actingAs($this->user)
            ->get('/appointments?view=week&date=2026-11-26')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('grey_ranges', 7)
                ->where('grey_ranges.2026-11-23', $open)
                ->where('grey_ranges.2026-11-24', $open)
                ->where('grey_ranges.2026-11-25', $closed)
                ->where('grey_ranges.2026-11-26', $open)
                ->where('grey_ranges.2026-11-27', $open)
                ->where('grey_ranges.2026-11-28', $open)
                ->where('grey_ranges.2026-11-29', $closed));
    }

    public function test_a_changed_schedule_changes_the_ranges(): void
    {
        Setting::current()->update([
            'opening_time' => '08:30',
            'lunch_start' => '12:30',
            'lunch_end' => '14:00',
            'closing_time' => '18:15',
            'operating_sunday' => true,
            'operating_tuesday' => false,
        ]);

        $this->actingAs($this->user)
            ->get('/appointments?view=week&date=2026-11-24')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('grey_ranges.2026-11-23', [
                    ['start' => 0, 'end' => 8 * 60 + 30],
                    ['start' => 12 * 60 + 30, 'end' => 14 * 60],
                    ['start' => 18 * 60 + 15, 'end' => 24 * 60],
                ])
                ->where('grey_ranges.2026-11-24', [['start' => 0, 'end' => 24 * 60]])
                ->where('grey_ranges.2026-11-29', [
                    ['start' => 0, 'end' => 8 * 60 + 30],
                    ['start' => 12 * 60 + 30, 'end' => 14 * 60],
                    ['start' => 18 * 60 + 15, 'end' => 24 * 60],
                ]));
    }

    public function test_appointments_and_time_blocks_in_grey_time_are_still_sent(): void
    {
        Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-29 10:00:00', 'ends_at' => '2026-11-29 10:30:00', 'duration_minutes' => 30]);
        TimeBlock::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-29 12:00:00', 'ends_at' => '2026-11-29 13:00:00']);

        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-29')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('appointments', 1)
                ->has('time_blocks', 1));
    }

    public function test_an_appointment_in_grey_time_on_a_closed_day_is_not_blocked(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post('/appointments', [
                'client_id' => $client->id,
                'service_id' => $service->id,
                'date' => '2026-11-29',
                'start_time' => '12:30',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('appointments', ['user_id' => $this->user->id, 'starts_at' => '2026-11-29 12:30:00']);
    }
}
