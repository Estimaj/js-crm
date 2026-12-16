<?php

namespace Tests\Feature\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Setting;
use App\Models\TimeBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GridStartTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_a_tuesday_with_nothing_booked_starts_at_morning_opening(): void
    {
        $this->assertDayStart('2026-11-24', 9 * 60);
    }

    public function test_a_closed_sunday_with_nothing_booked_starts_at_morning_opening(): void
    {
        $this->assertDayStart('2026-11-29', 9 * 60);
    }

    public function test_an_appointment_on_a_closed_sunday_at_five_starts_the_day_at_five_and_is_in_the_grid(): void
    {
        $this->appointmentAt('2026-11-29 05:00:00');

        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-29')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('grid_start', 5 * 60)
                ->has('appointments', 1)
                ->where('appointments.0.start', 5 * 60));
    }

    public function test_an_appointment_after_morning_opening_does_not_move_the_start(): void
    {
        $this->appointmentAt('2026-11-24 11:00:00');

        $this->assertDayStart('2026-11-24', 9 * 60);
    }

    public function test_an_appointment_at_six_moves_the_start_in_each_of_the_five_statuses(): void
    {
        foreach (AppointmentStatus::cases() as $status) {
            $this->appointmentAt('2026-11-24 06:00:00', ['status' => $status]);

            $this->assertDayStart('2026-11-24', 6 * 60);

            Appointment::query()->delete();
        }
    }

    public function test_a_timed_time_block_at_seven_moves_the_start(): void
    {
        TimeBlock::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-24 07:00:00', 'ends_at' => '2026-11-24 08:00:00']);

        $this->assertDayStart('2026-11-24', 7 * 60);
    }

    public function test_an_all_day_time_block_does_not_move_the_start(): void
    {
        TimeBlock::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-24 00:00:00', 'ends_at' => '2026-11-25 00:00:00']);

        $this->assertDayStart('2026-11-24', 9 * 60);
    }

    public function test_a_day_in_the_middle_of_a_timed_time_block_over_several_days_starts_at_morning_opening(): void
    {
        TimeBlock::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-23 22:00:00', 'ends_at' => '2026-11-26 10:00:00']);

        $this->assertDayStart('2026-11-24', 9 * 60);
    }

    public function test_the_week_start_is_the_earliest_counted_item_across_the_week(): void
    {
        $this->appointmentAt('2026-11-24 06:00:00');
        $this->appointmentAt('2026-11-29 05:00:00');

        $this->actingAs($this->user)
            ->get('/appointments?view=week&date=2026-11-24')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('grid_start', 5 * 60));
    }

    public function test_a_week_with_no_counted_items_starts_at_morning_opening(): void
    {
        $this->actingAs($this->user)
            ->get('/appointments?view=week&date=2026-11-24')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('grid_start', 9 * 60));
    }

    public function test_an_item_outside_the_shown_week_does_not_move_the_start(): void
    {
        $this->appointmentAt('2026-12-01 05:00:00');

        $this->actingAs($this->user)
            ->get('/appointments?view=week&date=2026-11-24')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('grid_start', 9 * 60));
    }

    public function test_another_staff_members_appointment_does_not_move_the_start(): void
    {
        $this->appointmentAt('2026-11-24 05:00:00', ['user_id' => User::factory()->create()->id]);
        TimeBlock::factory()->create(['user_id' => User::factory()->create()->id, 'starts_at' => '2026-11-24 05:30:00', 'ends_at' => '2026-11-24 06:00:00']);

        $this->assertDayStart('2026-11-24', 9 * 60);
    }

    public function test_an_appointment_at_half_past_eleven_at_night_shows_in_the_day_and_the_start_stays_at_opening(): void
    {
        $this->appointmentAt('2026-11-24 23:30:00');

        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-24')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('grid_start', 9 * 60)
                ->has('appointments', 1)
                ->where('appointments.0.start', 23 * 60 + 30));
    }

    public function test_the_start_follows_a_changed_morning_opening(): void
    {
        Setting::current()->update(['opening_time' => '08:30']);

        $this->assertDayStart('2026-11-24', 8 * 60 + 30);
    }

    private function assertDayStart(string $date, int $minutes): void
    {
        $this->actingAs($this->user)
            ->get("/appointments?view=day&date={$date}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('grid_start', $minutes));
    }

    /** @param array<string, mixed> $attributes */
    private function appointmentAt(string $startsAt, array $attributes = []): Appointment
    {
        return Appointment::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => $startsAt,
            'ends_at' => date('Y-m-d H:i:s', strtotime($startsAt) + 1800),
            'duration_minutes' => 30,
            ...$attributes,
        ]);
    }
}
