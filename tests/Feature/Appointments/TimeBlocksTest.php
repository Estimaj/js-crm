<?php

namespace Tests\Feature\Appointments;

use App\Models\Setting;
use App\Models\TimeBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TimeBlocksTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /** @param  array<string, mixed>  $overrides */
    private function create(array $overrides = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->user)->post('/appointments/time-blocks', array_merge([
            'date' => '2026-11-23',
            'start_time' => '14:00',
            'end_time' => '16:30',
            'reason' => 'Formação',
        ], $overrides));
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->post('/appointments/time-blocks', [])->assertRedirect('/login');
        $this->put('/appointments/time-blocks/1', [])->assertRedirect('/login');
        $this->delete('/appointments/time-blocks/1')->assertRedirect('/login');
    }

    public function test_it_creates_a_time_block_for_the_logged_in_staff_member(): void
    {
        $this->create()->assertSessionHasNoErrors();

        $block = TimeBlock::query()->sole();
        $this->assertSame($this->user->id, $block->user_id);
        $this->assertSame('2026-11-23 14:00:00', $block->starts_at->toDateTimeString());
        $this->assertSame('2026-11-23 16:30:00', $block->ends_at->toDateTimeString());
        $this->assertSame('Formação', $block->reason);
    }

    public function test_the_reason_is_optional(): void
    {
        $this->create(['reason' => ''])->assertSessionHasNoErrors();

        $this->assertNull(TimeBlock::query()->sole()->reason);
    }

    public function test_it_blocks_a_whole_day(): void
    {
        $this->create(['all_day' => true, 'start_time' => null, 'end_time' => null])->assertSessionHasNoErrors();

        $block = TimeBlock::query()->sole();
        $this->assertSame('2026-11-23 00:00:00', $block->starts_at->toDateTimeString());
        $this->assertSame('2026-11-24 00:00:00', $block->ends_at->toDateTimeString());
        $this->assertTrue($block->isWholeDay());
    }

    public function test_it_blocks_several_whole_days(): void
    {
        $this->create(['all_day' => true, 'end_date' => '2026-11-25'])->assertSessionHasNoErrors();

        $this->assertSame('2026-11-26 00:00:00', TimeBlock::query()->sole()->ends_at->toDateTimeString());
    }

    public function test_the_end_must_be_after_the_start(): void
    {
        $this->create(['start_time' => '16:00', 'end_time' => '16:00'])->assertSessionHasErrors('end_time');
        $this->create(['start_time' => '16:00', 'end_time' => '15:00'])->assertSessionHasErrors('end_time');

        $this->assertSame(0, TimeBlock::query()->count());
    }

    public function test_times_are_required_unless_the_block_is_a_whole_day(): void
    {
        $this->create(['start_time' => null, 'end_time' => null])->assertSessionHasErrors(['start_time', 'end_time']);
    }

    public function test_it_edits_a_time_block(): void
    {
        $block = TimeBlock::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->put('/appointments/time-blocks/'.$block->id, [
            'date' => '2026-11-24',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'reason' => 'Dentista',
        ])->assertSessionHasNoErrors();

        $block->refresh();
        $this->assertSame('2026-11-24 09:00:00', $block->starts_at->toDateTimeString());
        $this->assertSame('2026-11-24 10:00:00', $block->ends_at->toDateTimeString());
        $this->assertSame('Dentista', $block->reason);
    }

    public function test_it_deletes_a_time_block_for_good(): void
    {
        $block = TimeBlock::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->delete('/appointments/time-blocks/'.$block->id)->assertRedirect();

        $this->assertDatabaseMissing('time_blocks', ['id' => $block->id]);
    }

    public function test_another_staff_members_time_block_cannot_be_edited_or_deleted(): void
    {
        $other = TimeBlock::factory()->create();

        $this->actingAs($this->user)->put('/appointments/time-blocks/'.$other->id, [
            'date' => '2026-11-24', 'start_time' => '09:00', 'end_time' => '10:00',
        ])->assertNotFound();
        $this->actingAs($this->user)->delete('/appointments/time-blocks/'.$other->id)->assertNotFound();

        $this->assertSame('2026-11-23 14:00:00', $other->fresh()->starts_at->toDateTimeString());
    }

    public function test_the_reason_is_trimmed_and_a_blank_one_is_stored_as_null(): void
    {
        $this->create(['reason' => '  Formação  '])->assertSessionHasNoErrors();
        $this->create(['reason' => '   '])->assertSessionHasNoErrors();

        $this->assertSame(['Formação', null], TimeBlock::query()->orderBy('id')->pluck('reason')->all());
    }

    public function test_the_appointments_page_lists_only_the_logged_in_staff_members_blocks(): void
    {
        TimeBlock::factory()->create(['user_id' => $this->user->id, 'reason' => 'Minha']);
        TimeBlock::factory()->create(['reason' => 'Doutra pessoa']);

        $this->actingAs($this->user)->get('/appointments?view=day&date=2026-11-23')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('time_blocks', 1)
                ->where('time_blocks.0.reason', 'Minha')
                ->where('time_blocks.0.date', '2026-11-23')
                ->where('time_blocks.0.start', 14 * 60)
                ->where('time_blocks.0.duration_minutes', 120)
                ->where('time_blocks.0.all_day', false));
    }

    public function test_blocks_outside_the_visible_range_are_left_out(): void
    {
        TimeBlock::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-30 10:00:00', 'ends_at' => '2026-11-30 11:00:00']);

        $this->actingAs($this->user)->get('/appointments?view=week&date=2026-11-23')->assertInertia(fn (Assert $page) => $page->has('time_blocks', 0));
    }

    public function test_a_multi_day_block_is_clipped_to_each_visible_day(): void
    {
        TimeBlock::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-22 20:00:00',
            'ends_at' => '2026-11-24 09:00:00',
        ]);

        $this->actingAs($this->user)->get('/appointments?view=week&date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->has('time_blocks', 2)
                ->where('time_blocks.0.date', '2026-11-23')
                ->where('time_blocks.0.start', 0)
                ->where('time_blocks.0.duration_minutes', 1440)
                ->where('time_blocks.1.date', '2026-11-24')
                ->where('time_blocks.1.duration_minutes', 540));
    }

    public function test_a_timed_block_can_end_at_2359(): void
    {
        $this->create(['start_time' => '22:00', 'end_time' => '23:59'])->assertSessionHasNoErrors();

        $block = TimeBlock::query()->sole();
        $this->assertSame('2026-11-23 22:00:00', $block->starts_at->toDateTimeString());
        $this->assertSame('2026-11-23 23:59:00', $block->ends_at->toDateTimeString());
        $this->assertFalse($block->isWholeDay());
    }

    public function test_a_timed_block_cannot_end_at_or_after_midnight(): void
    {
        $this->create(['start_time' => '22:00', 'end_time' => '24:00'])
            ->assertSessionHasErrors(['end_time' => 'O fim não pode passar da meia-noite.']);
        $this->create(['start_time' => '22:00', 'end_time' => '24:01'])
            ->assertSessionHasErrors(['end_time' => 'O fim não pode passar da meia-noite.']);
        $this->create(['start_time' => '22:00', 'end_time' => '25:30'])
            ->assertSessionHasErrors(['end_time' => 'O fim não pode passar da meia-noite.']);
        $this->create(['start_time' => '22:00', 'end_time' => 'abc'])->assertSessionHasErrors('end_time');
        // 00:00 to 24:00 would be stored as a whole day, so a timed block cannot take that shape.
        $this->create(['start_time' => '00:00', 'end_time' => '24:00'])
            ->assertSessionHasErrors(['end_time' => 'O fim não pode passar da meia-noite.']);

        $this->assertSame(0, TimeBlock::query()->count());
    }

    public function test_a_timed_end_before_its_start_says_a_block_cannot_pass_midnight(): void
    {
        $this->create(['start_time' => '23:00', 'end_time' => '00:30'])
            ->assertSessionHasErrors(['end_time' => 'O fim tem de ser depois do início. Um bloqueio não pode passar da meia-noite.']);
        $this->create(['start_time' => '23:00', 'end_time' => '23:00'])
            ->assertSessionHasErrors(['end_time' => 'O fim tem de ser depois do início.']);

        $this->assertSame(0, TimeBlock::query()->count());
    }

    public function test_a_timed_block_never_spans_two_days(): void
    {
        $this->create(['start_time' => '14:00', 'end_time' => '16:00', 'end_date' => '2026-11-25'])->assertSessionHasNoErrors();

        $block = TimeBlock::query()->sole();
        $this->assertSame('2026-11-23 14:00:00', $block->starts_at->toDateTimeString());
        $this->assertSame('2026-11-23 16:00:00', $block->ends_at->toDateTimeString());
    }

    public function test_an_end_date_before_the_date_does_not_refuse_a_timed_block(): void
    {
        $this->create(['date' => '2026-11-25', 'end_date' => '2026-11-23', 'start_time' => '10:00', 'end_time' => '11:00'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-25 11:00:00', TimeBlock::query()->sole()->ends_at->toDateTimeString());
    }

    public function test_a_timed_block_edited_with_an_end_date_stays_on_one_day(): void
    {
        $block = TimeBlock::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->put('/appointments/time-blocks/'.$block->id, [
            'date' => '2026-11-24', 'end_date' => '2026-11-27', 'start_time' => '09:00', 'end_time' => '23:30',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-11-24 23:30:00', $block->fresh()->ends_at->toDateTimeString());
    }

    public function test_a_block_starting_before_five_is_accepted_and_shown_in_the_agenda(): void
    {
        $this->create(['start_time' => '03:00', 'end_time' => '04:00'])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->get('/appointments?view=day&date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->has('time_blocks', 1)
                ->where('time_blocks.0.start', 3 * 60)
                ->where('grid_start', 3 * 60));
    }

    public function test_a_block_saved_to_run_until_midnight_is_drawn_to_midnight_and_opens_at_23_59(): void
    {
        // Saved before the form stopped at 23:59: it runs to the next midnight, which the form cannot show.
        TimeBlock::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-23 22:00:00',
            'ends_at' => '2026-11-24 00:00:00',
        ]);

        $this->actingAs($this->user)->get('/appointments?view=day&date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->has('time_blocks', 1)
                ->where('time_blocks.0.start', 22 * 60)
                ->where('time_blocks.0.duration_minutes', 120)
                ->where('time_blocks.0.all_day', false)
                ->where('time_blocks.0.end_date', '2026-11-23')
                ->where('time_blocks.0.end_time', '23:59'));
    }

    public function test_the_page_carries_morning_opening_as_the_default_start_time(): void
    {
        Setting::current()->update(['opening_time' => '08:30']);

        $this->actingAs($this->user)->get('/appointments?view=day&date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page->where('default_start_time', '08:30'));
    }

    public function test_a_whole_day_block_reports_its_last_day(): void
    {
        $this->create(['all_day' => true, 'end_date' => '2026-11-24']);

        $this->actingAs($this->user)->get('/appointments?view=day&date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->where('time_blocks.0.all_day', true)
                ->where('time_blocks.0.start_date', '2026-11-23')
                ->where('time_blocks.0.end_date', '2026-11-24'));
    }
}
