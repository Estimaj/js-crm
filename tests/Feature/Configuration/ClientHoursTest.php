<?php

namespace Tests\Feature\Configuration;

use App\Models\Appointment;
use App\Models\Setting;
use App\Models\TimeBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientHoursTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function schedule(array $overrides = []): array
    {
        return array_merge([
            'opening_time' => '10:30',
            'lunch_start' => '13:15',
            'lunch_end' => '14:00',
            'closing_time' => '18:45',
            'operating_days' => [1, 3, 5],
        ], $overrides);
    }

    public function test_a_fresh_install_has_the_first_run_hours(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/configuration')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('configuration')
                ->where('client_hours.opening_time', '09:00')
                ->where('client_hours.lunch_start', '12:00')
                ->where('client_hours.lunch_end', '13:00')
                ->where('client_hours.closing_time', '19:00')
                ->where('client_hours.operating_days', [1, 2, 4, 5, 6])
            );
    }

    public function test_an_existing_settings_row_gets_the_first_run_hours_when_migrating(): void
    {
        // The old layout: a settings row that only knew the Hourly rate.
        $this->artisan('migrate:rollback', ['--step' => 1, '--path' => 'database/migrations/2026_12_14_100001_add_client_hours_to_settings_table.php'])
            ->assertSuccessful();
        $this->assertSame(1, Setting::query()->count());

        $this->artisan('migrate')->assertSuccessful();

        $setting = Setting::current()->refresh();
        $this->assertSame('09:00', $setting->opening_time);
        $this->assertSame('12:00', $setting->lunch_start);
        $this->assertSame('13:00', $setting->lunch_end);
        $this->assertSame('19:00', $setting->closing_time);
        $this->assertSame([1, 2, 4, 5, 6], $setting->operatingDays());
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->put('/configuration/client-hours', $this->schedule())->assertRedirect('/login');
    }

    public function test_a_saved_schedule_is_shown_again_when_definicoes_is_reopened(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/configuration/client-hours', $this->schedule())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/configuration');

        $this->get('/configuration')
            ->assertInertia(fn (Assert $page) => $page
                ->where('client_hours.opening_time', '10:30')
                ->where('client_hours.lunch_start', '13:15')
                ->where('client_hours.lunch_end', '14:00')
                ->where('client_hours.closing_time', '18:45')
                ->where('client_hours.operating_days', [1, 3, 5])
            );
        $this->assertSame(1, Setting::query()->count());
    }

    public function test_saving_the_schedule_leaves_the_hourly_rate_alone(): void
    {
        Setting::current()->update(['hourly_rate' => 12_500]);
        $this->actingAs(User::factory()->create());

        $this->put('/configuration/client-hours', $this->schedule())->assertSessionHasNoErrors();

        $this->assertSame(12_500, Setting::current()->hourly_rate);
    }

    public function test_the_days_can_be_sent_in_any_order(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/configuration/client-hours', $this->schedule(['operating_days' => [7, 1]]))
            ->assertSessionHasNoErrors();

        $this->assertSame([1, 7], Setting::current()->operatingDays());
    }

    #[DataProvider('missingTimes')]
    public function test_a_missing_time_is_refused_in_portuguese(string $field, string $message): void
    {
        $this->actingAs(User::factory()->create());
        $before = Setting::current()->toArray();

        $payload = $this->schedule();
        unset($payload[$field]);

        $this->from('/configuration')
            ->put('/configuration/client-hours', $payload)
            ->assertSessionHasErrors([$field => $message])
            ->assertRedirect('/configuration');

        $this->assertSame($before, Setting::current()->toArray());
    }

    /** @return array<string, array{string, string}> */
    public static function missingTimes(): array
    {
        return [
            'morning opening' => ['opening_time', 'Indique a abertura da manhã.'],
            'lunch start' => ['lunch_start', 'Indique o início do almoço.'],
            'lunch end' => ['lunch_end', 'Indique o fim do almoço.'],
            'closing time' => ['closing_time', 'Indique a hora de fecho.'],
        ];
    }

    public function test_an_empty_time_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/configuration')
            ->put('/configuration/client-hours', $this->schedule(['lunch_end' => '']))
            ->assertSessionHasErrors('lunch_end');
    }

    public function test_a_time_that_is_not_a_time_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/configuration')
            ->put('/configuration/client-hours', $this->schedule(['closing_time' => '25:00']))
            ->assertSessionHasErrors('closing_time');
    }

    #[DataProvider('wrongOrders')]
    public function test_each_wrong_order_is_refused_in_portuguese(array $times, string $field, string $message): void
    {
        $this->actingAs(User::factory()->create());
        $before = Setting::current()->toArray();

        $this->from('/configuration')
            ->put('/configuration/client-hours', $this->schedule($times))
            ->assertSessionHasErrors([$field => $message])
            ->assertRedirect('/configuration');

        $this->assertSame($before, Setting::current()->toArray());
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public static function wrongOrders(): array
    {
        return [
            'opening after lunch start' => [['opening_time' => '13:00', 'lunch_start' => '12:00'], 'lunch_start', 'O início do almoço tem de ser depois da abertura.'],
            'opening equal to lunch start' => [['opening_time' => '12:00', 'lunch_start' => '12:00'], 'lunch_start', 'O início do almoço tem de ser depois da abertura.'],
            'lunch start after lunch end' => [['lunch_start' => '14:00', 'lunch_end' => '13:00'], 'lunch_end', 'O fim do almoço tem de ser depois do início.'],
            'lunch start equal to lunch end' => [['lunch_start' => '13:00', 'lunch_end' => '13:00'], 'lunch_end', 'O fim do almoço tem de ser depois do início.'],
            'lunch end after closing' => [['lunch_end' => '19:30', 'closing_time' => '19:00'], 'closing_time', 'O fecho tem de ser depois do fim do almoço.'],
            'lunch end equal to closing' => [['lunch_end' => '19:00', 'closing_time' => '19:00'], 'closing_time', 'O fecho tem de ser depois do fim do almoço.'],
        ];
    }

    #[DataProvider('noOperatingDay')]
    public function test_a_schedule_with_no_operating_day_is_refused_in_portuguese(array $payload): void
    {
        $this->actingAs(User::factory()->create());
        $before = Setting::current()->toArray();

        $this->from('/configuration')
            ->put('/configuration/client-hours', array_merge($this->schedule(), $payload))
            ->assertSessionHasErrors(['operating_days' => 'Escolha pelo menos um dia de atendimento.'])
            ->assertRedirect('/configuration');

        $this->assertSame($before, Setting::current()->toArray());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function noOperatingDay(): array
    {
        return [
            'empty list' => [['operating_days' => []]],
            'missing' => [['operating_days' => null]],
        ];
    }

    public function test_an_unknown_weekday_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/configuration')
            ->put('/configuration/client-hours', $this->schedule(['operating_days' => [1, 8]]))
            ->assertSessionHasErrors('operating_days.1');
    }

    public function test_saving_the_schedule_leaves_appointments_and_time_blocks_unchanged(): void
    {
        $this->actingAs(User::factory()->create());

        // One outside the new hours (a Wednesday evening, on a day the schedule closes).
        $appointment = Appointment::factory()->create([
            'starts_at' => '2026-12-16 21:00:00',
            'ends_at' => '2026-12-16 22:00:00',
        ]);
        $block = TimeBlock::factory()->create();
        $appointmentBefore = Appointment::query()->findOrFail($appointment->id)->getAttributes();
        $blockBefore = TimeBlock::query()->findOrFail($block->id)->getAttributes();

        $this->put('/configuration/client-hours', $this->schedule(['operating_days' => [1]]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Appointment::query()->count());
        $this->assertSame(1, TimeBlock::query()->count());
        $this->assertSame($appointmentBefore, Appointment::query()->findOrFail($appointment->id)->getAttributes());
        $this->assertSame($blockBefore, TimeBlock::query()->findOrFail($block->id)->getAttributes());
    }
}
