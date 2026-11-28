<?php

namespace App\Http\Controllers;

use App\Http\Requests\HourlyRateUpdateRequest;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ConfigurationController extends Controller
{
    public function edit(): Response
    {
        $thousandths = Setting::current()->hourly_rate;
        $fraction = rtrim(sprintf('%03d', $thousandths % 1000), '0');

        return Inertia::render('configuration', [
            // Euros as typed in the form: two decimals, a third only when needed.
            'hourly_rate' => intdiv($thousandths, 1000).','.str_pad($fraction, 2, '0'),
        ]);
    }

    public function update(HourlyRateUpdateRequest $request): RedirectResponse
    {
        Setting::current()->update(['hourly_rate' => $request->hourlyRateThousandths()]);

        return to_route('configuration.edit');
    }
}
