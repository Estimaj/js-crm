<?php

namespace App\Services\Business;

use App\Models\Expense;
use App\Models\Purchase;
use Carbon\CarbonImmutable;

/**
 * The Expense and confirmed Purchase lines of Financeiro's money table for a
 * period. Pending Expenses are included; the Revenue line comes from Balance.
 * Amounts are thousandths (ADR 0002).
 */
final class MoneyLinesService
{
    /**
     * @return array{expenses: list<Expense>, purchases: list<Purchase>}
     */
    public function between(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'expenses' => Expense::query()
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get()
                ->all(),
            'purchases' => Purchase::query()
                ->confirmed()
                ->with('supplier')
                ->withSum('lines as total', 'total_paid')
                ->whereBetween('purchase_date', [$start->toDateString(), $end->toDateString()])
                ->orderByDesc('purchase_date')
                ->orderByDesc('id')
                ->get()
                ->all(),
        ];
    }
}
