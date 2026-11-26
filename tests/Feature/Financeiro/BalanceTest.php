<?php

namespace Tests\Feature\Financeiro;

use App\Enums\PurchaseStatus;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Obligation;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\Business\BalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BalanceTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{revenue: int, payments_received: int, expenses: int, profit: int, expected_balance: int} */
    private function november(): array
    {
        return (new BalanceService)->between(
            CarbonImmutable::parse('2026-11-01', 'Europe/Lisbon'),
            CarbonImmutable::parse('2026-11-30', 'Europe/Lisbon'),
        );
    }

    private function appointment(string $status, int $price, string $startsAt): Appointment
    {
        return Appointment::factory()->create(['status' => $status, 'price' => $price, 'starts_at' => $startsAt, 'ends_at' => $startsAt]);
    }

    private function purchase(int $total, string $date, bool $confirmed = true): Purchase
    {
        $purchase = Purchase::factory()->create(['purchase_date' => $date]);
        $purchase->forceFill(['status' => $confirmed ? PurchaseStatus::Confirmed->value : PurchaseStatus::UnderReview->value])->save();
        $purchase->lines()->create(['product_id' => Product::factory()->create()->id, 'units_received' => 1_000, 'total_paid' => $total]);

        return $purchase;
    }

    public function test_an_empty_range_is_all_zeros(): void
    {
        $this->assertSame(
            ['revenue' => 0, 'payments_received' => 0, 'expenses' => 0, 'profit' => 0, 'expected_balance' => 0],
            $this->november(),
        );
    }

    public function test_revenue_counts_only_completed_appointments(): void
    {
        $this->appointment('completed', 50_000, '2026-11-10 10:00:00');
        $this->appointment('pending', 20_000, '2026-11-11 10:00:00');
        $this->appointment('confirmed', 10_000, '2026-11-12 10:00:00');
        $this->appointment('cancelled', 7_000, '2026-11-13 10:00:00');
        $this->appointment('no_show', 3_000, '2026-11-14 10:00:00');

        $this->assertSame(50_000, $this->november()['revenue']);
    }

    public function test_despesas_count_paid_expenses_and_confirmed_purchases_but_not_pending_expenses(): void
    {
        Expense::factory()->paid()->create(['amount' => 40_000, 'date' => '2026-11-05']);
        Expense::factory()->pending()->create(['amount' => 90_000, 'date' => '2026-11-06']);
        $this->purchase(25_000, '2026-11-07');
        $this->purchase(60_000, '2026-11-08', confirmed: false);

        $this->assertSame(65_000, $this->november()['expenses']);
    }

    public function test_a_paid_expense_counts_on_its_own_date_not_the_day_it_was_marked_paid(): void
    {
        Expense::factory()->paid()->create(['amount' => 40_000, 'date' => '2026-10-20', 'paid_at' => '2026-11-10 09:00:00']);
        Expense::factory()->paid()->create(['amount' => 15_000, 'date' => '2026-11-20', 'paid_at' => '2026-12-02 09:00:00']);

        $this->assertSame(15_000, $this->november()['expenses']);
    }

    public function test_obligations_never_change_despesas_profit_or_the_expected_balance(): void
    {
        $this->appointment('completed', 100_000, '2026-11-10 10:00:00');
        Expense::factory()->paid()->create(['amount' => 30_000, 'date' => '2026-11-05']);
        $before = $this->november();

        Obligation::factory()->create(['amount' => 70_000, 'due_date' => '2026-11-15']);
        Obligation::factory()->done()->create(['amount' => 80_000, 'due_date' => '2026-11-20']);
        Obligation::factory()->withoutAmount()->create(['due_date' => '2026-11-25']);

        $this->assertSame($before, $this->november());
    }

    public function test_profit_is_revenue_minus_despesas(): void
    {
        $this->appointment('completed', 100_000, '2026-11-10 10:00:00');
        Expense::factory()->paid()->create(['amount' => 30_000, 'date' => '2026-11-05']);
        $this->purchase(20_000, '2026-11-07');
        Expense::factory()->pending()->create(['amount' => 500_000, 'date' => '2026-11-06']);

        $this->assertSame(50_000, $this->november()['profit']);
    }

    public function test_profit_can_be_negative(): void
    {
        Expense::factory()->paid()->create(['amount' => 30_000, 'date' => '2026-11-05']);

        $this->assertSame(-30_000, $this->november()['profit']);
    }

    public function test_expected_balance_adds_open_appointments_and_takes_off_every_expense_and_confirmed_purchase(): void
    {
        $this->appointment('completed', 100_000, '2026-11-10 10:00:00');
        $this->appointment('pending', 20_000, '2026-11-20 10:00:00');
        $this->appointment('confirmed', 30_000, '2026-11-21 10:00:00');
        $this->appointment('cancelled', 9_000, '2026-11-22 10:00:00');
        $this->appointment('no_show', 8_000, '2026-11-23 10:00:00');
        Expense::factory()->paid()->create(['amount' => 10_000, 'date' => '2026-11-05']);
        Expense::factory()->pending()->create(['amount' => 40_000, 'date' => '2026-11-25']);
        $this->purchase(5_000, '2026-11-07');
        $this->purchase(70_000, '2026-11-08', confirmed: false);

        $this->assertSame(100_000 + 20_000 + 30_000 - 10_000 - 40_000 - 5_000, $this->november()['expected_balance']);
    }

    public function test_deleted_purchases_do_not_count(): void
    {
        $this->purchase(25_000, '2026-11-07')->delete();

        $this->assertSame(0, $this->november()['expenses']);
    }

    public function test_payments_are_counted_by_their_received_date(): void
    {
        $appointment = $this->appointment('completed', 100_000, '2026-10-31 10:00:00');
        Payment::factory()->for($appointment)->create(['amount' => 30_000, 'received_on' => '2026-11-02']);
        Payment::factory()->for($appointment)->create(['amount' => 20_000, 'received_on' => '2026-10-31']);
        Payment::factory()->for($appointment)->create(['amount' => 10_000, 'received_on' => '2026-12-01']);
        Payment::factory()->for($appointment)->create(['amount' => 5_000, 'received_on' => '2026-11-15'])->delete();

        $this->assertSame(30_000, $this->november()['payments_received']);
    }

    public function test_the_range_includes_both_days_and_ends_at_midnight_in_lisbon(): void
    {
        $this->appointment('completed', 1_000, '2026-10-31 23:59:59');
        $this->appointment('completed', 2_000, '2026-11-01 00:00:00');
        $this->appointment('completed', 4_000, '2026-11-30 23:59:59');
        $this->appointment('completed', 8_000, '2026-12-01 00:00:00');
        Expense::factory()->paid()->create(['amount' => 100, 'date' => '2026-10-31']);
        Expense::factory()->paid()->create(['amount' => 200, 'date' => '2026-11-01']);
        Expense::factory()->paid()->create(['amount' => 400, 'date' => '2026-11-30']);
        Expense::factory()->paid()->create(['amount' => 800, 'date' => '2026-12-01']);

        $figures = $this->november();

        $this->assertSame(6_000, $figures['revenue']);
        $this->assertSame(600, $figures['expenses']);
    }

    public function test_a_single_day_range_in_summer_time_covers_that_lisbon_day(): void
    {
        $this->appointment('completed', 1_000, '2026-06-30 23:59:00');
        $this->appointment('completed', 2_000, '2026-07-01 00:00:00');
        $this->appointment('completed', 4_000, '2026-07-01 23:59:00');
        $this->appointment('completed', 8_000, '2026-07-02 00:00:00');

        $day = CarbonImmutable::parse('2026-07-01', 'Europe/Lisbon');

        $this->assertSame(6_000, (new BalanceService)->between($day, $day)['revenue']);
    }

    /** @return array{figures: array<string, int>, groups: array<string, array{total: int, rows: list<array{description: string, amount: int}>}>, purchases: int, partial: bool, vat: array{sales: int, costs: int, difference: int}} */
    private function novemberReport(string $end = '2026-11-30'): array
    {
        return (new BalanceService)->report(
            CarbonImmutable::parse('2026-11-01', 'Europe/Lisbon'),
            CarbonImmutable::parse($end, 'Europe/Lisbon'),
        );
    }

    public function test_the_report_groups_paid_expenses_by_kind_and_sums_sub_rows_by_description(): void
    {
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-01']);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 5_000, 'date' => '2026-11-15']);
        Expense::factory()->paid()->fixed()->create(['description' => 'Luz', 'amount' => 8_000, 'date' => '2026-11-03']);
        Expense::factory()->paid()->variable()->create(['description' => 'Limpeza', 'amount' => 4_000, 'date' => '2026-11-04']);
        Expense::factory()->paid()->other()->create(['description' => 'Segurança Social', 'amount' => 12_000, 'date' => '2026-11-05']);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 99_000, 'date' => '2026-10-31']);

        $groups = $this->novemberReport()['groups'];

        $this->assertSame(43_000, $groups['fixed']['total']);
        $this->assertSame([['description' => 'Renda', 'amount' => 35_000], ['description' => 'Luz', 'amount' => 8_000]], $groups['fixed']['rows']);
        $this->assertSame(4_000, $groups['variable']['total']);
        $this->assertSame([['description' => 'Limpeza', 'amount' => 4_000]], $groups['variable']['rows']);
        $this->assertSame(12_000, $groups['other']['total']);
        $this->assertSame([['description' => 'Segurança Social', 'amount' => 12_000]], $groups['other']['rows']);
    }

    public function test_the_report_leaves_pending_expenses_out(): void
    {
        Expense::factory()->pending()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-01']);

        $groups = $this->novemberReport()['groups'];

        $this->assertSame(0, $groups['fixed']['total']);
        $this->assertSame([], $groups['fixed']['rows']);
    }

    public function test_the_report_carries_the_confirmed_purchases_total_and_the_balance_figures(): void
    {
        $this->appointment('completed', 100_000, '2026-11-10 10:00:00');
        $this->purchase(25_000, '2026-11-07');
        $this->purchase(60_000, '2026-11-08', confirmed: false);

        $report = $this->novemberReport();

        $this->assertSame(25_000, $report['purchases']);
        $this->assertSame(100_000, $report['figures']['revenue']);
        $this->assertSame(75_000, $report['figures']['profit']);
    }

    public function test_the_range_is_partial_when_it_ends_after_today(): void
    {
        $this->travelTo('2026-11-23 12:00:00');

        $this->assertFalse($this->novemberReport('2026-11-23')['partial']);
        $this->assertFalse($this->novemberReport('2026-11-22')['partial']);
        $this->assertTrue($this->novemberReport('2026-12-31')['partial']);
    }

    public function test_vat_on_sales_is_the_revenue_at_23_over_123(): void
    {
        $this->appointment('completed', 123_000, '2026-11-10 10:00:00');
        $this->appointment('confirmed', 999_000, '2026-11-11 10:00:00');

        $this->assertSame(23_000, $this->novemberReport()['vat']['sales']);
    }

    public function test_vat_on_costs_uses_each_expenses_own_rate_and_only_paid_ones(): void
    {
        Expense::factory()->paid()->fixed()->create(['amount' => 123_000, 'vat_rate' => 23, 'date' => '2026-11-02']);
        Expense::factory()->paid()->fixed()->create(['amount' => 50_000, 'vat_rate' => 0, 'date' => '2026-11-03']);
        Expense::factory()->pending()->fixed()->create(['amount' => 999_000, 'vat_rate' => 23, 'date' => '2026-11-04']);

        $this->assertSame(23_000, $this->novemberReport()['vat']['costs']);
    }

    public function test_vat_on_costs_uses_each_confirmed_purchases_own_rate_and_leaves_out_those_under_review(): void
    {
        $this->purchase(246_000, '2026-11-05');
        $zero = $this->purchase(80_000, '2026-11-06');
        $zero->forceFill(['vat_rate' => 0])->save();
        $this->purchase(999_000, '2026-11-07', confirmed: false);

        $this->assertSame(46_000, $this->novemberReport()['vat']['costs']);
    }

    public function test_vat_is_worked_out_per_item_in_whole_thousandths_then_summed(): void
    {
        Expense::factory()->paid()->fixed()->create(['amount' => 1_000, 'vat_rate' => 23, 'date' => '2026-11-02']);
        Expense::factory()->paid()->fixed()->create(['amount' => 1_000, 'vat_rate' => 23, 'date' => '2026-11-03']);

        // 1000 x 23 / 123 = 186.99 -> 187 each.
        $this->assertSame(374, $this->novemberReport()['vat']['costs']);
    }

    public function test_the_vat_difference_is_sales_minus_costs_and_never_changes_profit(): void
    {
        $this->appointment('completed', 123_000, '2026-11-10 10:00:00');
        Expense::factory()->paid()->fixed()->create(['amount' => 246_000, 'vat_rate' => 23, 'date' => '2026-11-02']);
        $before = $this->november();

        $report = $this->novemberReport();

        $this->assertSame(['sales' => 23_000, 'costs' => 46_000, 'difference' => -23_000], $report['vat']);
        $this->assertSame($before, $report['figures']);
    }
}
