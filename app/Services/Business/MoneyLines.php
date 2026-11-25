<?php

namespace App\Services\Business;

use App\Models\Expense;
use App\Models\Purchase;
use Carbon\CarbonImmutable;

/**
 * The lines of Financeiro's money table for a period: the Revenue as one
 * "Serviços" line, every Expense (pending ones too) and every confirmed
 * Purchase. Amounts are thousandths (ADR 0002).
 */
final class MoneyLines
{
    public function __construct(private readonly Balance $balance) {}

    /**
     * @return array{revenue: int, expenses: list<Expense>, purchases: list<Purchase>}
     */
    public function between(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'revenue' => $this->balance->between($start, $end)['revenue'],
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
