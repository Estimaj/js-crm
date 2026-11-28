<?php

namespace App\Http\Controllers;

use App\Enums\TimeOfDay;
use App\Services\Dashboard\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the dashboard page. The figures come from the DashboardService.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $now = CarbonImmutable::now();
        $dashboard = DashboardService::at($now);

        return Inertia::render('dashboard', [
            'date_label' => mb_strtoupper($now->locale('pt')->translatedFormat('l, j \d\e F \d\e Y')),
            'greeting' => TimeOfDay::fromHour($now->hour)->label(),
            'first_name' => explode(' ', trim($request->user()->name))[0],
            'today' => $dashboard->today($request->user()),
            'today_pending' => $dashboard->todayPending($request->user()),
            'today_date' => $dashboard->todayDate(),
            'revenue' => $dashboard->revenue(),
            'margin' => $dashboard->margin(),
            'finance' => $dashboard->finance(),
            'low_stock' => $dashboard->lowStock(),
            'obligations' => $dashboard->obligations(),
        ]);
    }
}
