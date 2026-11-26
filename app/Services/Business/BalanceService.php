<?php

namespace App\Services\Business;

use App\Enums\AppointmentStatus;
use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use Carbon\CarbonImmutable;

/**
 * The salon's figures over a period: Revenue, Payments received, Despesas,
 * Profit and Expected balance, in thousandths (ADR 0002). Only confirmed
 * money counts in Despesas and Profit; the Expected balance also counts what
 * is not settled yet.
 */
final class BalanceService
{
    /** The VAT rate of the salon's sales, in percent. Appointments carry no VAT field. */
    private const SALES_VAT_RATE = 23;

    /**
     * The figures from the start day to the end day, both included, as
     * Europe/Lisbon days.
     *
     * @return array{revenue: int, payments_received: int, expenses: int, profit: int, expected_balance: int}
     */
    public function between(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $timezone = config('app.timezone');
        $first = CarbonImmutable::parse($start->toDateString(), $timezone)->startOfDay();
        $after = CarbonImmutable::parse($end->toDateString(), $timezone)->startOfDay()->addDay();

        $revenue = $this->appointments($first, $after, [AppointmentStatus::Completed]);
        $open = $this->appointments($first, $after, [AppointmentStatus::Pending, AppointmentStatus::Confirmed]);

        $paidExpenses = $this->expenses($first, $after, ExpenseStatus::Paid);
        $allExpenses = $this->expenses($first, $after);
        $purchases = $this->purchases($first, $after);

        $despesas = $paidExpenses + $purchases;

        return [
            'revenue' => $revenue,
            'payments_received' => $this->paymentsReceived($first, $after),
            'expenses' => $despesas,
            'profit' => $revenue - $despesas,
            'expected_balance' => $revenue + $open - $allExpenses - $purchases,
        ];
    }

    /**
     * What Relatórios shows: the figures, the paid Expenses grouped by kind
     * with sub-rows summed by description, the confirmed Purchases' total, the
     * reference VAT (on sales, on costs and their difference; it never changes
     * Profit) and whether the range ends after today (Europe/Lisbon).
     *
     * @return array{figures: array{revenue: int, payments_received: int, expenses: int, profit: int, expected_balance: int}, groups: array<string, array{total: int, rows: list<array{description: string, amount: int}>}>, purchases: int, vat: array{sales: int, costs: int, difference: int}, partial: bool}
     */
    public function report(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $timezone = config('app.timezone');
        $first = CarbonImmutable::parse($start->toDateString(), $timezone)->startOfDay();
        $last = CarbonImmutable::parse($end->toDateString(), $timezone)->startOfDay();
        $after = $last->addDay();

        $groups = [];
        foreach (ExpenseKind::cases() as $kind) {
            $rows = Expense::query()
                ->where('status', ExpenseStatus::Paid->value)
                ->where('kind', $kind->value)
                ->where('date', '>=', $first->toDateString())
                ->where('date', '<', $after->toDateString())
                ->selectRaw('description, SUM(amount) as amount')
                ->groupBy('description')
                ->orderByDesc('amount')
                ->orderBy('description')
                ->get()
                ->map(fn (Expense $expense) => ['description' => $expense->description, 'amount' => (int) $expense->amount])
                ->all();

            $groups[$kind->value] = ['total' => array_sum(array_column($rows, 'amount')), 'rows' => $rows];
        }

        $figures = $this->between($start, $end);
        $onSales = self::vatIn($figures['revenue'], self::SALES_VAT_RATE);
        $onCosts = $this->vatOnCosts($first, $after);

        return [
            'figures' => $figures,
            'groups' => $groups,
            'purchases' => $this->purchases($first, $after),
            'vat' => ['sales' => $onSales, 'costs' => $onCosts, 'difference' => $onSales - $onCosts],
            'partial' => $last->toDateString() > CarbonImmutable::now($timezone)->toDateString(),
        ];
    }

    /**
     * The price of the Appointments with one of the statuses that start in the period.
     *
     * @param  list<AppointmentStatus>  $statuses
     */
    private function appointments(CarbonImmutable $from, CarbonImmutable $to, array $statuses): int
    {
        return (int) Appointment::query()
            ->whereIn('status', array_map(fn (AppointmentStatus $status) => $status->value, $statuses))
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->sum('price');
    }

    private function paymentsReceived(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) Payment::query()
            ->where('received_on', '>=', $from->toDateString())
            ->where('received_on', '<', $to->toDateString())
            ->sum('amount');
    }

    /** The Expenses on their own date, all of them or only those with the status. */
    private function expenses(CarbonImmutable $from, CarbonImmutable $to, ?ExpenseStatus $status = null): int
    {
        return (int) Expense::query()
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->toDateString())
            ->sum('amount');
    }

    /** The VAT inside each paid Expense and confirmed Purchase at its own rate, worked out per item in thousandths, then summed. */
    private function vatOnCosts(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $expenses = Expense::query()
            ->where('status', ExpenseStatus::Paid->value)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->toDateString())
            ->get(['amount', 'vat_rate'])
            ->sum(fn (Expense $expense) => self::vatIn((int) $expense->amount, $expense->vat_rate));

        $purchases = Purchase::query()
            ->confirmed()
            ->where('purchase_date', '>=', $from->toDateString())
            ->where('purchase_date', '<', $to->toDateString())
            ->withSum('lines as total', 'total_paid')
            ->get()
            ->sum(fn (Purchase $purchase) => self::vatIn((int) $purchase->total, $purchase->vat_rate));

        return (int) $expenses + (int) $purchases;
    }

    /** The VAT inside a gross amount: amount × rate / (100 + rate), rounded to whole thousandths. */
    private static function vatIn(int $amount, int $rate): int
    {
        return (int) round($amount * $rate / (100 + $rate));
    }

    /** The line totals of confirmed Purchases on their purchase date. */
    private function purchases(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) PurchaseLine::query()
            ->whereHas('purchase', fn ($query) => $query
                ->confirmed()
                ->where('purchase_date', '>=', $from->toDateString())
                ->where('purchase_date', '<', $to->toDateString()))
            ->sum('total_paid');
    }
}
