<?php

namespace App\Services\Dashboard;

use App\Enums\AppointmentStatus;
use App\Enums\ObligationStatus;
use App\Enums\QuantityUnit;
use App\Enums\StockMovementType;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\Obligation;
use App\Models\Product;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Appointments\AppointmentRowService;
use App\Services\Business\BalanceService;
use App\Services\Business\ObligationsService;
use App\Support\Format;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Salon's Revenue, margin and Expenses, the week, what to reorder and the
 * Staff member's Today list. Every figure is calculated from the data.
 */
final class DashboardService
{
    /** The statuses the Today list shows; Cancelled and No-show are left out. */
    private const TODAY_STATUSES = [AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Completed];

    private readonly CarbonImmutable $today;

    private readonly CarbonImmutable $tomorrow;

    private readonly CarbonImmutable $monthStart;

    private readonly CarbonImmutable $weekStart;

    private ?int $monthRevenue = null;

    public function __construct(private readonly CarbonImmutable $now)
    {
        $this->today = $now->startOfDay();
        $this->tomorrow = $this->today->addDay();
        $this->monthStart = $now->startOfMonth();
        $this->weekStart = $now->startOfWeek();
    }

    /** The date the Today list is for, as Y-m-d. */
    public function todayDate(): string
    {
        return $this->today->toDateString();
    }

    public static function at(CarbonImmutable $now): self
    {
        return new self($now);
    }

    /**
     * The Staff member's Appointments of today, leaving out Cancelled and No-show.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function today(User $user): Collection
    {
        return Appointment::query()
            ->where('user_id', $user->id)
            ->where('starts_at', '>=', $this->today)
            ->where('starts_at', '<', $this->tomorrow)
            ->whereIn('status', array_map(fn (AppointmentStatus $status) => $status->value, self::TODAY_STATUSES))
            ->with(['client', 'service'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Appointment $appointment) => (new AppointmentRowService)->today($appointment))
            ->values();
    }

    /** How many of the Staff member's Appointments of today are still Pending. */
    public function todayPending(User $user): int
    {
        return Appointment::query()
            ->where('user_id', $user->id)
            ->where('starts_at', '>=', $this->today)
            ->where('starts_at', '<', $this->tomorrow)
            ->where('status', AppointmentStatus::Pending->value)
            ->count();
    }

    /** @return array{today: string, today_change: ?int, month: string, month_change: ?int} */
    public function revenue(): array
    {
        $today = $this->revenueBetween($this->today, $this->tomorrow);
        $month = $this->monthRevenue();
        $lastMonthStart = $this->monthStart->subMonthNoOverflow();
        $sameDaysLastMonth = $lastMonthStart->addDays(min($this->now->day, $lastMonthStart->daysInMonth));

        return [
            'today' => Format::money($today),
            'today_change' => self::change($today, $this->revenueBetween($this->today->subDay(), $this->today)),
            'month' => Format::money($month),
            'month_change' => self::change($month, $this->revenueBetween($lastMonthStart, $sameDaysLastMonth)),
        ];
    }

    /** @return array{amount: string, percent: ?int} */
    public function margin(): array
    {
        $margin = $this->marginBetween($this->monthStart, $this->tomorrow);
        $monthRevenue = $this->monthRevenue();

        return [
            'amount' => Format::money($margin),
            'percent' => $monthRevenue > 0 ? Rounding::halfUp($margin * 100 / $monthRevenue) : null,
        ];
    }

    /** @return array{days: Collection<int, array{label: string, revenue: int, expenses: int}>, month_revenue: string, change: ?int} */
    public function finance(): array
    {
        $days = collect(range(0, 6))->map(function (int $offset) {
            $day = $this->weekStart->addDays($offset);

            return [
                'label' => Weekday::from($day->dayOfWeekIso)->label(),
                'revenue' => $this->revenueBetween($day, $day->addDay()),
                'expenses' => $this->expenses($day),
            ];
        });

        return [
            'days' => $days->values(),
            'month_revenue' => Format::money($this->monthRevenue()),
            'change' => self::change(
                $this->revenueBetween($this->weekStart, $this->tomorrow),
                $this->revenueBetween($this->weekStart->subWeek(), $this->tomorrow->subWeek()),
            ),
        ];
    }

    /** @return Collection<int, array{id: int, name: string, stock: string, minimum_quantity: string}> */
    public function lowStock(): Collection
    {
        return Product::query()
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
            ->values();
    }

    /** The percentage change, or null when the previous period is zero and there is nothing to compare. */
    private static function change(int $current, int $previous): ?int
    {
        return $previous === 0 ? null : Rounding::halfUp(($current - $previous) * 100 / $previous);
    }

    /** Revenue from the start of the month to now, calculated once per page. */
    private function monthRevenue(): int
    {
        return $this->monthRevenue ??= $this->revenueBetween($this->monthStart, $this->tomorrow);
    }

    /** The price of Completed Appointments in the period, paid or not. */
    private function revenueBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) Appointment::query()
            ->completed()
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->sum('price');
    }

    /** The Visit margins in the period: price, less the duration at the stored Hourly rate, less the stock used net of Reversals. */
    private function marginBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $visits = Appointment::query()
            ->completed()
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

    /** The Expenses of the day from the Balance service: paid Expenses on their date plus confirmed Purchases. */
    private function expenses(CarbonImmutable $day): int
    {
        return (new BalanceService)->between($day, $day)['expenses'];
    }

    /**
     * The to-do Obligations that are overdue or due within one calendar month
     * from today, by due date, each with its tone from the Obligations service.
     *
     * @return Collection<int, array{id: int, type: string, description: string, due_date: string, amount: string, tone: string}>
     */
    public function obligations(): Collection
    {
        $obligations = app(ObligationsService::class);

        return Obligation::query()
            ->where('status', ObligationStatus::Todo->value)
            ->where('due_date', '<=', $this->today->addMonthNoOverflow()->toDateString())
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Obligation $obligation) => [
                'id' => $obligation->id,
                'type' => $obligation->type->label(),
                'description' => $obligation->description,
                'due_date' => Format::date($obligation->due_date),
                'amount' => $obligation->amount === null ? 'a confirmar' : Format::money($obligation->amount),
                'tone' => $obligations->tone($obligation)->value,
            ])
            ->values();
    }
}
