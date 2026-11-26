<?php

namespace App\Http\Controllers;

use App\Http\Requests\DateRangeRequest;
use App\Models\Expense;
use App\Models\Purchase;
use App\Services\Business\BalanceService;
use App\Services\Business\MoneyLinesService;
use App\Support\Format;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the Financeiro page for the chosen period. The figures come from the Balance service
 * and the money table from the MoneyLines service.
 */
class FinanceiroController extends Controller
{
    public function __invoke(DateRangeRequest $request, BalanceService $balance, MoneyLinesService $moneyLines): Response
    {
        $start = $request->start();
        $end = $request->end();
        $figures = $balance->between($start, $end);
        $lines = $moneyLines->between($start, $end);

        return Inertia::render('financeiro', [
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'today' => now()->toDateString(),
            'cards' => [
                'revenue' => Format::money($figures['revenue']),
                'expenses' => Format::money($figures['expenses']),
                'profit' => Format::money($figures['profit']),
                'expected_balance' => Format::money($figures['expected_balance']),
                'payments_received' => Format::money($figures['payments_received']),
            ],
            'services_revenue' => Format::money($figures['revenue']),
            'expenses' => array_map(fn (Expense $expense) => [
                'id' => $expense->id,
                'description' => $expense->description,
                'kind' => $expense->kind->label(),
                'kind_value' => $expense->kind->value,
                'amount' => Format::money($expense->amount),
                'amount_input' => Format::moneyInput($expense->amount),
                'date_value' => $expense->date->toDateString(),
                'vat_rate' => $expense->vat_rate,
                'date' => Format::date($expense->date),
                'status' => $expense->status->value,
            ], $lines['expenses']),
            'purchases' => array_map(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'supplier' => $purchase->supplier->name,
                'total' => Format::money((int) $purchase->total),
                'date' => Format::date($purchase->purchase_date),
            ], $lines['purchases']),
        ]);
    }
}
