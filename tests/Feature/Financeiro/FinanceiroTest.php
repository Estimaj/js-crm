<?php

namespace Tests\Feature\Financeiro;

use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceiroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/financeiro')->assertRedirect('/login');
    }

    public function test_financeiro_defaults_to_the_current_month_and_carries_the_card_figures(): void
    {
        $this->actingAs(User::factory()->create());

        $visit = Appointment::factory()->create(['status' => 'completed', 'price' => 100_000, 'starts_at' => '2026-11-10 10:00:00']);
        Appointment::factory()->create(['status' => 'confirmed', 'price' => 20_000, 'starts_at' => '2026-11-28 10:00:00']);
        Appointment::factory()->create(['status' => 'completed', 'price' => 999_000, 'starts_at' => '2026-10-31 10:00:00']);
        Payment::factory()->for($visit)->create(['amount' => 60_000, 'received_on' => '2026-11-12']);
        Expense::factory()->paid()->create(['amount' => 30_000, 'date' => '2026-11-05']);
        Expense::factory()->pending()->create(['amount' => 10_000, 'date' => '2026-11-27']);

        $this->get('/financeiro')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('financeiro')
                ->where('range', ['from' => '2026-11-01', 'to' => '2026-11-30'])
                ->where('cards.revenue', "100,00\u{00A0}€")
                ->where('cards.expenses', "30,00\u{00A0}€")
                ->where('cards.profit', "70,00\u{00A0}€")
                ->where('cards.expected_balance', "80,00\u{00A0}€")
                ->where('cards.payments_received', "60,00\u{00A0}€")
            );
    }

    public function test_a_past_quarter_shows_that_quarters_figures(): void
    {
        $this->actingAs(User::factory()->create());

        Appointment::factory()->create(['status' => 'completed', 'price' => 50_000, 'starts_at' => '2026-07-01 09:00:00']);
        Appointment::factory()->create(['status' => 'completed', 'price' => 70_000, 'starts_at' => '2026-09-30 18:00:00']);
        Appointment::factory()->create(['status' => 'completed', 'price' => 999_000, 'starts_at' => '2026-10-01 09:00:00']);
        Expense::factory()->paid()->create(['amount' => 20_000, 'date' => '2026-08-15']);

        $this->get('/financeiro?start=2026-07-01&end=2026-09-30')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('range', ['from' => '2026-07-01', 'to' => '2026-09-30'])
                ->where('cards.revenue', "120,00\u{00A0}€")
                ->where('cards.expenses', "20,00\u{00A0}€")
                ->where('cards.profit', "100,00\u{00A0}€")
            );
    }

    public function test_a_past_year_shows_that_years_figures(): void
    {
        $this->actingAs(User::factory()->create());

        Appointment::factory()->create(['status' => 'completed', 'price' => 40_000, 'starts_at' => '2025-01-01 09:00:00']);
        Appointment::factory()->create(['status' => 'completed', 'price' => 60_000, 'starts_at' => '2025-12-31 18:00:00']);
        Appointment::factory()->create(['status' => 'completed', 'price' => 999_000, 'starts_at' => '2026-01-02 09:00:00']);

        $this->get('/financeiro?start=2025-01-01&end=2025-12-31')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('range', ['from' => '2025-01-01', 'to' => '2025-12-31'])
                ->where('cards.revenue', "100,00\u{00A0}€")
            );
    }

    public function test_an_end_before_the_start_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/financeiro')
            ->get('/financeiro?start=2026-11-10&end=2026-11-01')
            ->assertRedirect('/financeiro')
            ->assertSessionHasErrors('end');
    }

    public function test_invalid_or_incomplete_dates_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/financeiro?start=nonsense&end=2026-11-01')->assertSessionHasErrors('start');
        $this->get('/financeiro?start=2026-02-30&end=2026-03-01')->assertSessionHasErrors('start');
        $this->get('/financeiro?start=2026-11-01')->assertSessionHasErrors('end');
    }
}
