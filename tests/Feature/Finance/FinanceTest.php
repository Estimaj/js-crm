<?php

namespace Tests\Feature\Finance;

use App\Enums\PurchaseStatus;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/finance')->assertRedirect('/login');
    }

    public function test_the_old_portuguese_addresses_no_longer_exist(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/financeiro')->assertNotFound();
        $this->get('/obrigacoes')->assertNotFound();
        $this->get('/relatorios')->assertNotFound();
    }

    public function test_finance_defaults_to_the_current_month_and_carries_the_card_figures(): void
    {
        $this->actingAs(User::factory()->create());

        $visit = Appointment::factory()->create(['status' => 'completed', 'price' => 100_000, 'starts_at' => '2026-11-10 10:00:00']);
        Appointment::factory()->create(['status' => 'confirmed', 'price' => 20_000, 'starts_at' => '2026-11-28 10:00:00']);
        Appointment::factory()->create(['status' => 'completed', 'price' => 999_000, 'starts_at' => '2026-10-31 10:00:00']);
        Payment::factory()->for($visit)->create(['amount' => 60_000, 'received_on' => '2026-11-12']);
        Expense::factory()->paid()->create(['amount' => 30_000, 'date' => '2026-11-05']);
        Expense::factory()->pending()->create(['amount' => 10_000, 'date' => '2026-11-27']);

        $this->get('/finance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('finance')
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

        $this->get('/finance?start=2026-07-01&end=2026-09-30')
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

        $this->get('/finance?start=2025-01-01&end=2025-12-31')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('range', ['from' => '2025-01-01', 'to' => '2025-12-31'])
                ->where('cards.revenue', "100,00\u{00A0}€")
            );
    }

    public function test_the_money_table_lists_revenue_expenses_and_confirmed_purchases_in_the_range(): void
    {
        $this->actingAs(User::factory()->create());

        Appointment::factory()->create(['status' => 'completed', 'price' => 100_000, 'starts_at' => '2026-11-10 10:00:00']);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-05']);
        Expense::factory()->pending()->create(['description' => 'Luz', 'amount' => 10_000, 'date' => '2026-11-27']);
        Expense::factory()->paid()->create(['description' => 'Fora do mes', 'amount' => 5_000, 'date' => '2026-10-31']);
        $this->purchase('Beauty Supply', 45_000, '2026-11-12', true);
        $this->purchase('Em revisao', 99_000, '2026-11-12', false);
        $this->purchase('Outro mes', 99_000, '2026-10-12', true);

        $this->get('/finance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('services_revenue', "100,00\u{00A0}€")
                ->has('expenses', 2)
                ->where('expenses.0.description', 'Luz')
                ->where('expenses.0.status', 'pending')
                ->where('expenses.0.amount', "10,00\u{00A0}€")
                ->where('expenses.0.date', '27/11/2026')
                ->where('expenses.1.description', 'Renda')
                ->where('expenses.1.kind', 'Fixa')
                ->where('expenses.1.status', 'paid')
                ->has('purchases', 1)
                ->where('purchases.0.supplier', 'Beauty Supply')
                ->where('purchases.0.total', "45,00\u{00A0}€")
                ->where('purchases.0.date', '12/11/2026')
                ->has('purchases.0.id')
                // The pending Expense is listed but does not count in the cards.
                ->where('cards.expenses', "75,00\u{00A0}€")
            );
    }

    private function purchase(string $supplier, int $total, string $date, bool $confirmed): Purchase
    {
        $purchase = Purchase::factory()->for(Supplier::factory()->create(['name' => $supplier]))->create(['purchase_date' => $date]);
        $purchase->forceFill(['status' => $confirmed ? PurchaseStatus::Confirmed->value : PurchaseStatus::UnderReview->value])->save();
        $purchase->lines()->create(['product_id' => Product::factory()->create()->id, 'units_received' => 1_000, 'total_paid' => $total]);

        return $purchase;
    }

    public function test_an_end_before_the_start_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/finance')
            ->get('/finance?start=2026-11-10&end=2026-11-01')
            ->assertRedirect('/finance')
            ->assertSessionHasErrors('end');
    }

    public function test_invalid_or_incomplete_dates_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/finance?start=nonsense&end=2026-11-01')->assertSessionHasErrors('start');
        $this->get('/finance?start=2026-02-30&end=2026-03-01')->assertSessionHasErrors('start');
        $this->get('/finance?start=2026-11-01')->assertSessionHasErrors('end');
    }
}
