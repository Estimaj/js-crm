<?php

namespace Tests\Feature\Definicoes;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HourlyRateTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_single_settings_row_exists_after_migrating(): void
    {
        $this->assertSame(1, Setting::query()->count());
        $this->assertSame(0, Setting::query()->first()->hourly_rate);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/definicoes')->assertRedirect('/login');
        $this->put('/definicoes', ['hourly_rate' => '10'])->assertRedirect('/login');
    }

    public function test_definicoes_shows_the_current_hourly_rate_in_euros(): void
    {
        Setting::current()->update(['hourly_rate' => 12_500]);
        $this->actingAs(User::factory()->create());

        $this->get('/definicoes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('definicoes')
                ->where('hourly_rate', '12,50')
            );
    }

    #[DataProvider('validRates')]
    public function test_a_staff_member_can_change_the_hourly_rate(string $input, int $stored): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/definicoes', ['hourly_rate' => $input])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/definicoes');

        $this->assertSame($stored, Setting::current()->hourly_rate);
        $this->assertSame(1, Setting::query()->count());
    }

    /** @return array<string, array{string, int}> */
    public static function validRates(): array
    {
        return [
            'comma decimal' => ['12,50', 12_500],
            'dot decimal' => ['12.5', 12_500],
            'whole euros' => ['15', 15_000],
            'three decimals' => ['0,333', 333],
            'zero' => ['0', 0],
        ];
    }

    #[DataProvider('invalidRates')]
    public function test_invalid_hourly_rates_are_rejected(?string $input): void
    {
        Setting::current()->update(['hourly_rate' => 9_000]);
        $this->actingAs(User::factory()->create());

        $this->from('/definicoes')
            ->put('/definicoes', ['hourly_rate' => $input])
            ->assertSessionHasErrors('hourly_rate')
            ->assertRedirect('/definicoes');

        $this->assertSame(9_000, Setting::current()->hourly_rate);
    }

    /** @return array<string, array{?string}> */
    public static function invalidRates(): array
    {
        return [
            'empty' => [''],
            'missing' => [null],
            'negative' => ['-5'],
            'text' => ['abc'],
            'too many decimals' => ['1,2345'],
            'absurdly large' => ['99999999999'],
        ];
    }
}
