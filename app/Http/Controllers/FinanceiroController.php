<?php

namespace App\Http\Controllers;

use App\Http\Requests\DateRangeRequest;
use App\Services\Business\Balance;
use App\Support\Format;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the Financeiro page for the chosen period. The figures come from the Balance service.
 */
class FinanceiroController extends Controller
{
    public function __invoke(DateRangeRequest $request, Balance $balance): Response
    {
        $start = $request->start();
        $end = $request->end();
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
