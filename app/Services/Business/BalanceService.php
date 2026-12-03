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
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Appointments\VisitCostService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The salon's figures over a period: Revenue, Payments received, Expenses,
 * Profit and Expected balance, in thousandths (ADR 0002). Only confirmed
 * money counts in Expenses and Profit; the Expected balance also counts what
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

        $expenses = $paidExpenses + $purchases;

        return [
            'revenue' => $revenue,
            'payments_received' => $this->paymentsReceived($first, $after),
            'expenses' => $expenses,
            'profit' => $revenue - $expenses,
            'expected_balance' => $revenue + $open - $allExpenses - $purchases,
        ];
    }

    /**
     * What Reports shows: the figures, the paid Expenses grouped by kind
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
     * The Completed Appointments that start in the period, totalled per Service category
     * (the one each Appointment holds, archived ones included): price, Visit cost and
     * Visit margin. Sorted by name; a category with neither visits in the period nor an active Service is left out.
     *
     * Each category carries its Services (the active ones of the category, with zeros when unvisited,
     * and archived ones that were visited), which add up to it.
     *
     * @return list<array{name: string, revenue: int, cost: int, margin: int, services: list<array{name: string, revenue: int, cost: int, margin: int}>}>
     */
    public function servicesByCategory(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $timezone = config('app.timezone');
        $first = CarbonImmutable::parse($start->toDateString(), $timezone)->startOfDay();
        $after = CarbonImmutable::parse($end->toDateString(), $timezone)->startOfDay()->addDay();

        $visits = Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->where('starts_at', '>=', $first)
            ->where('starts_at', '<', $after)
            ->get(['id', 'service_id', 'service_category_id', 'price', 'duration_minutes', 'hourly_rate']);

        $costs = (new VisitCostService)->costs($visits);
        $visitsByCategory = $visits->groupBy('service_category_id');
        // The active Services in an active category with no visit in the period; a moved Service sits with its visits only.
        $activeByCategory = Service::query()
            ->whereIn('service_category_id', ServiceCategory::query()->select('id'))
            ->whereNotIn('id', $visits->pluck('service_id')->unique())
            ->get(['id', 'name', 'service_category_id'])
            ->groupBy('service_category_id');

        $categoryIds = $visitsByCategory->keys()->merge($activeByCategory->keys())->unique();
        $names = ServiceCategory::withTrashed()->whereIn('id', $categoryIds)->pluck('name', 'id');
        $serviceNames = Service::withTrashed()->whereIn('id', $visits->pluck('service_id')->unique())->pluck('name', 'id');

        return $categoryIds
            ->map(fn ($categoryId) => $this->categoryRow(
                (string) $names[$categoryId],
                $visitsByCategory->get($categoryId, collect()),
                $activeByCategory->get($categoryId, collect()),
                $costs,
                $serviceNames,
            ))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * One category row: its visited Services plus its active unvisited ones, and the category as their sum.
     *
     * @param  Collection<int, Appointment>  $visits  the category's visits
     * @param  Collection<int, Service>  $activeServices  the category's active Services with no visit in the period
     * @param  Collection<int, int>  $costs  the Visit cost of each visit, by id
     * @param  Collection<int, string>  $serviceNames  the visited Services' names, by id
     * @return array{name: string, revenue: int, cost: int, margin: int, services: list<array{name: string, revenue: int, cost: int, margin: int}>}
     */
    private function categoryRow(string $name, Collection $visits, Collection $activeServices, Collection $costs, Collection $serviceNames): array
    {
        $rows = $visits->groupBy('service_id')->map(function ($visitsOfService, $serviceId) use ($costs, $serviceNames) {
            $revenue = (int) $visitsOfService->sum('price');
            // The Visit cost as shown (to the cent), so cost and margin never drift a cent from the revenue.
            $cost = Format::roundToCent((int) $visitsOfService->sum(fn (Appointment $visit) => $costs[$visit->id]));

            return ['name' => (string) $serviceNames[$serviceId], 'revenue' => $revenue, 'cost' => $cost, 'margin' => $revenue - $cost];
        });

        // An active Service of the category with no visits in the period is listed with nothing.
        foreach ($activeServices as $service) {
            $rows->push(['name' => $service->name, 'revenue' => 0, 'cost' => 0, 'margin' => 0]);
        }

        $rows = $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        // The category is the sum of its Service rows.
        return [
            'name' => $name,
            'revenue' => (int) $rows->sum('revenue'),
            'cost' => (int) $rows->sum('cost'),
            'margin' => (int) $rows->sum('margin'),
            'services' => $rows->all(),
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
