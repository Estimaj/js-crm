<?php

namespace Tests\Feature\Reports;

use App\Enums\PurchaseStatus;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private const EUR = "\u{00A0}€";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
    }

    private function revenue(int $price, string $startsAt = '2026-11-10 10:00:00'): void
    {
        Appointment::factory()->create(['status' => 'completed', 'price' => $price, 'starts_at' => $startsAt, 'ends_at' => $startsAt]);
    }

    private function purchase(int $total, string $date): void
    {
        $purchase = Purchase::factory()->create(['purchase_date' => $date]);
        $purchase->forceFill(['status' => PurchaseStatus::Confirmed->value])->save();
        $purchase->lines()->create(['product_id' => Product::factory()->create()->id, 'units_received' => 1_000, 'total_paid' => $total]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_the_old_portuguese_address_no_longer_exists(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/relatorios')->assertNotFound();
    }

    public function test_reports_defaults_to_the_current_month_and_marks_it_partial(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports')
                ->where('range', ['from' => '2026-11-01', 'to' => '2026-11-30'])
                ->where('partial', true)
            );
    }

    public function test_a_finished_range_is_not_partial_and_validates_like_finance(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/reports?start=2026-10-01&end=2026-10-31')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('range', ['from' => '2026-10-01', 'to' => '2026-10-31'])
            ->where('partial', false));
        $this->get('/reports?start=2026-10-31&end=2026-10-01')->assertSessionHasErrors('end');
        $this->get('/reports?start=2026-10-01')->assertSessionHasErrors('end');
    }

    public function test_the_balance_has_groups_with_sub_rows_the_purchases_line_and_profit(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(100_000);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-01']);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 10_000, 'date' => '2026-11-02']);
        Expense::factory()->paid()->variable()->create(['description' => 'Limpeza', 'amount' => 5_000, 'date' => '2026-11-03']);
        Expense::factory()->paid()->other()->create(['description' => 'Segurança Social', 'amount' => 10_000, 'date' => '2026-11-04']);
        Expense::factory()->pending()->fixed()->create(['description' => 'Luz', 'amount' => 99_000, 'date' => '2026-11-05']);
        $this->purchase(15_000, '2026-11-06');

        $eur = self::EUR;

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.0', ['key' => 'revenue', 'description' => 'Faturação', 'amount' => "100,00{$eur}", 'percent' => '100,0%', 'rows' => []])
                ->where('sections.1.description', 'Despesas fixas')
                ->where('sections.1.amount', "40,00{$eur}")
                ->where('sections.1.percent', '40,0%')
                ->where('sections.1.rows', [['description' => 'Renda', 'amount' => "40,00{$eur}", 'percent' => '40,0%']])
                ->where('sections.2.description', 'Despesas variáveis')
                ->where('sections.2.amount', "20,00{$eur}")
                ->where('sections.2.rows.0.description', 'Limpeza')
                ->where('sections.2.rows.1', ['description' => 'Compras de produtos', 'amount' => "15,00{$eur}", 'percent' => '15,0%'])
                ->where('sections.3.description', 'Outras despesas')
                ->where('sections.3.rows.0.description', 'Segurança Social')
                ->where('sections.4', ['key' => 'profit', 'description' => 'Lucro', 'amount' => "30,00{$eur}", 'percent' => '30,0%', 'rows' => []])
                ->where('cards.revenue.amount', "100,00{$eur}")
                ->where('cards.expenses.amount', "70,00{$eur}")
                ->where('cards.expenses.percent', '70,0%')
                ->where('cards.profit.amount', "30,00{$eur}")
                ->where('cards.profit.percent', '30,0%')
            );
    }

    public function test_percentages_show_a_dash_when_revenue_is_zero(): void
    {
        $this->actingAs(User::factory()->create());

        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-01']);
        $this->purchase(10_000, '2026-11-02');

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.2.percent', '—')
                ->where('sections.2.rows.0.percent', '—')
                ->where('sections.3.percent', '—')
                ->where('sections.0.percent', '—')
                ->where('sections.1.percent', '—')
                ->where('sections.1.rows.0.percent', '—')
                ->where('sections.4.percent', '—')
                ->where('cards.expenses.percent', '—')
                ->where('cards.profit.percent', '—')
            );
    }

    public function test_the_vat_group_has_its_lines_and_total_and_flags_a_payable_difference(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(123_000);
        Expense::factory()->paid()->fixed()->create(['amount' => 61_500, 'vat_rate' => 23, 'date' => '2026-11-02']);
        Expense::factory()->paid()->fixed()->create(['amount' => 10_000, 'vat_rate' => 0, 'date' => '2026-11-03']);

        $eur = self::EUR;

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('vat', ['sales' => "23,00{$eur}", 'costs' => "11,50{$eur}", 'difference' => "11,50{$eur}", 'payable' => true])
            ->where('sections.4.description', 'Lucro')
            ->where('sections.4.amount', "51,50{$eur}"));
    }

    public function test_a_negative_vat_difference_is_not_flagged_and_profit_is_unchanged(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(123_000);
        Expense::factory()->paid()->fixed()->create(['amount' => 246_000, 'vat_rate' => 23, 'date' => '2026-11-02']);

        $eur = self::EUR;

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('vat.payable', false)
            ->where('vat.difference', "-23,00{$eur}")
            ->where('sections.4.amount', "-123,00{$eur}"));
    }
}
