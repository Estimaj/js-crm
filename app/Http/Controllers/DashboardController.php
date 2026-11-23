<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Product;
use App\Support\Format;
use App\Support\QuantityUnit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Staff member's day, what needs confirming, the Salon's Revenue and what
 * to reorder. Every figure is calculated from the data.
 */
class DashboardController extends Controller
{
    private const STATUS_LABELS = [
        'pending' => 'Pendente',
        'confirmed' => 'Confirmada',
        'completed' => 'Realizada',
    ];

    public function __invoke(Request $request): Response
    {
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $mine = Appointment::query()->where('user_id', $request->user()->id)->with(['client', 'service']);

        return Inertia::render('dashboard', [
            'today' => (clone $mine)
                ->where('starts_at', '>=', $today)
                ->where('starts_at', '<', $today->addDay())
                ->whereIn('status', array_keys(self::STATUS_LABELS))
                ->orderBy('starts_at')
                ->orderBy('id')
                ->get()
                ->map(fn (Appointment $appointment) => $this->row($appointment))
                ->values(),
            'pending' => (clone $mine)
                ->where('status', Appointment::PENDING)
                ->orderBy('starts_at')
                ->orderBy('id')
                ->get()
                ->map(fn (Appointment $appointment) => $this->row($appointment))
                ->values(),
            'revenue' => [
                'today' => Format::money($this->revenue($today, $today->addDay())),
                'month' => Format::money($this->revenue($now->startOfMonth(), $now->startOfMonth()->addMonth())),
            ],
            'low_stock' => Product::query()
                ->withStock()
                ->orderBy('name')
                ->get()
                ->filter(fn (Product $product) => $product->isLowStock())
                ->map(function (Product $product) {
                    $unit = QuantityUnit::from($product->unit);

                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'stock' => Format::quantity((int) $product->stock, $unit),
                        'minimum_quantity' => Format::quantity($product->minimum_quantity, $unit),
                    ];
                })
                ->values(),
        ]);
    }

    /** The price of Completed Appointments in the period, paid or not. */
    private function revenue(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) Appointment::query()
            ->where('status', 'completed')
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->sum('price');
    }

    /** @return array<string, mixed> */
    private function row(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'date' => Format::date($appointment->starts_at),
            'date_iso' => $appointment->starts_at->toDateString(),
            'time' => $appointment->starts_at->format('H:i'),
            'client_id' => $appointment->client_id,
            'client_name' => $appointment->client->name,
            'service_name' => $appointment->service->name,
            'status' => $appointment->status,
            'status_label' => self::STATUS_LABELS[$appointment->status] ?? $appointment->status,
        ];
    }
}
