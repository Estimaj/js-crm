<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\PurchaseStatus;
use App\Enums\QuantityUnit;
use App\Enums\StockMovementType;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\Product;
use App\Models\PurchaseLine;
use App\Models\Service;
use App\Models\StockMovement;
use App\Support\Format;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Staff member's day, the Salon's Revenue, margin and Despesas, and what to
 * reorder. Every figure is calculated from the data. Today's Appointments are
 * the logged-in Staff member's; everything else is salon-wide.
 */
class DashboardController extends Controller
{
    /** The statuses the Today list shows; Cancelled and No-show are left out. */
    private const TODAY_STATUSES = [AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Completed];

    public function __invoke(Request $request): Response
    {
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $tomorrow = $today->addDay();
        $monthStart = $now->startOfMonth();
        $weekStart = $now->startOfWeek();

        $todayRevenue = $this->revenue($today, $tomorrow);
        $monthRevenue = $this->revenue($monthStart, $tomorrow);
        $lastMonthStart = $monthStart->subMonthNoOverflow();
        $sameDaysLastMonth = $lastMonthStart->addDays(min($now->day, $lastMonthStart->daysInMonth));
        $margin = $this->margin($monthStart, $tomorrow);

        $days = collect(range(0, 6))->map(function (int $offset) use ($weekStart) {
            $day = $weekStart->addDays($offset);

            return [
                'label' => Weekday::from($day->dayOfWeekIso)->label(),
                'revenue' => $this->revenue($day, $day->addDay()),
                'expenses' => $this->expenses($day),
            ];
        });

        return Inertia::render('dashboard', [
            'date_label' => mb_strtoupper($now->locale('pt')->translatedFormat('l, j \d\e F \d\e Y')),
            'greeting' => match (true) {
                $now->hour >= 20 || $now->hour < 5 => 'Boa noite',
                $now->hour >= 12 => 'Boa tarde',
                default => 'Bom dia',
            },
            'first_name' => explode(' ', trim($request->user()->name))[0],
            'today' => Appointment::query()
                ->where('user_id', $request->user()->id)
                ->where('starts_at', '>=', $today)
                ->where('starts_at', '<', $tomorrow)
                ->whereIn('status', array_map(fn (AppointmentStatus $status) => $status->value, self::TODAY_STATUSES))
                ->with(['client', 'service'])
                ->orderBy('starts_at')
                ->orderBy('id')
                ->get()
                ->map(fn (Appointment $appointment) => $this->row($appointment))
                ->values(),
            'today_date' => $today->toDateString(),
            'revenue' => [
                'today' => Format::money($todayRevenue),
                'today_change' => self::change($todayRevenue, $this->revenue($today->subDay(), $today)),
                'month' => Format::money($monthRevenue),
                'month_change' => self::change($monthRevenue, $this->revenue($lastMonthStart, $sameDaysLastMonth)),
            ],
            'margin' => [
                'amount' => Format::money($margin),
                'percent' => $monthRevenue > 0 ? Rounding::halfUp($margin * 100 / $monthRevenue) : null,
            ],
            'finance' => [
                'days' => $days->values(),
                'month_revenue' => Format::money($monthRevenue),
                'change' => self::change(
                    $this->revenue($weekStart, $tomorrow),
                    $this->revenue($weekStart->subWeek(), $tomorrow->subWeek()),
                ),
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

    /** The percentage change, or null when the previous period is zero and there is nothing to compare. */
    private static function change(int $current, int $previous): ?int
    {
        return $previous === 0 ? null : Rounding::halfUp(($current - $previous) * 100 / $previous);
    }

    /** The price of Completed Appointments in the period, paid or not. */
    private function revenue(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->sum('price');
    }

    /** The Visit margins in the period: price, less the duration at the stored Hourly rate, less the stock used net of Reversals. */
    private function margin(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $visits = Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->get(['id', 'price', 'duration_minutes', 'hourly_rate']);

        // Outbound movements that were not reversed: a reopened and completed-again Visit counts its stock once.
        $stockCost = StockMovement::query()
            ->where('type', StockMovementType::Outbound->value)
            ->whereIn('appointment_id', $visits->modelKeys())
            ->whereDoesntHave('reversal')
            ->selectRaw('appointment_id, SUM(total_cost) as cost')
            ->groupBy('appointment_id')
            ->pluck('cost', 'appointment_id');

        return $visits->sum(fn (Appointment $visit) => $visit->price
            - Service::labourCost($visit->duration_minutes, $visit->hourly_rate)
            + (int) ($stockCost[$visit->id] ?? 0)); // outbound costs are stored negative
    }

    /** The totals of the confirmed Purchases made on the day. */
    private function expenses(CarbonImmutable $day): int
    {
        return (int) PurchaseLine::query()
            ->whereHas('purchase', fn ($query) => $query
                ->where('status', PurchaseStatus::Confirmed->value)
                ->whereDate('purchase_date', $day->toDateString()))
            ->sum('total_paid');
    }

    /** @return array<string, mixed> */
    private function row(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'time' => $appointment->starts_at->format('H:i'),
            'client_id' => $appointment->client_id,
            'client_name' => $appointment->client->name,
            'service_name' => $appointment->service->name,
            'status' => $appointment->status,
            'status_label' => AppointmentStatus::from($appointment->status)->label(),
        ];
    }
}
