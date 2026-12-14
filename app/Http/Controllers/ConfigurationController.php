<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientHoursUpdateRequest;
use App\Http\Requests\HourlyRateUpdateRequest;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ConfigurationController extends Controller
{
    public function edit(): Response
    {
        $setting = Setting::current();
        $thousandths = $setting->hourly_rate;
        $fraction = rtrim(sprintf('%03d', $thousandths % 1000), '0');

        return Inertia::render('configuration', [
            // Euros as typed in the form: two decimals, a third only when needed.
            'hourly_rate' => intdiv($thousandths, 1000).','.str_pad($fraction, 2, '0'),
            // The Client hours: "HH:MM" times and the ISO numbers of the operating weekdays.
            'client_hours' => [
                'opening_time' => $setting->opening_time,
                'lunch_start' => $setting->lunch_start,
                'lunch_end' => $setting->lunch_end,
                'closing_time' => $setting->closing_time,
                'operating_days' => $setting->operatingDays(),
            ],
        ]);
    }

    public function update(HourlyRateUpdateRequest $request): RedirectResponse
    {
        Setting::current()->update(['hourly_rate' => $request->hourlyRateThousandths()]);

        return to_route('configuration.edit');
    }

    public function updateClientHours(ClientHoursUpdateRequest $request): RedirectResponse
    {
        Setting::current()->update($request->clientHours());

        return to_route('configuration.edit');
    }
}
