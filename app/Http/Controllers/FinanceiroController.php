<?php

namespace App\Http\Controllers;

use App\Services\Business\Balance;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the Financeiro page. The figures come from the Balance service.
 */
class FinanceiroController extends Controller
{
    public function __invoke(Balance $balance): Response
    {
        $now = CarbonImmutable::now();
        $start = $now->startOfMonth();
        $end = $now->endOfMonth();
        $figures = $balance->between($start, $end);

        return Inertia::render('financeiro', [
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'cards' => [
                'revenue' => Format::money($figures['revenue']),
                'expenses' => Format::money($figures['expenses']),
                'profit' => Format::money($figures['profit']),
                'expected_balance' => Format::money($figures['expected_balance']),
                'payments_received' => Format::money($figures['payments_received']),
            ],
        ]);
    }
}
