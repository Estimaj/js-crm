<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentView;
use App\Http\Requests\AppointmentRequest;
use App\Http\Requests\AppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TimeBlock;
use App\Services\Appointments\AppointmentRowService;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\GreyTimeService;
use App\Services\Appointments\GridStartService;
use App\Services\Appointments\StatusDeskService;
use App\Support\Format;
use App\Support\Lanes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The logged-in Staff member's own Appointments, in a day or week grid.
 */
class AppointmentsController extends Controller
{
    public function __construct(
        private readonly StatusDeskService $statusDesk,
        private readonly BookingService $booking,
        private readonly AppointmentRowService $rows,
        private readonly GreyTimeService $greyTime,
        private readonly GridStartService $gridStart,
    ) {}

    public function index(Request $request): Response
    {
        $view = AppointmentView::tryFrom($request->string('view')->toString()) ?? AppointmentView::Week;
        $date = $this->date($request->string('date')->toString());
        $first = $view === AppointmentView::Week ? $date->startOfWeek() : $date;
        $dayCount = $view === AppointmentView::Week ? 7 : 1;

        $appointments = Appointment::query()
            ->where('user_id', $request->user()->id)
            ->where('starts_at', '>=', $first)
            ->where('starts_at', '<', $first->addDays($dayCount))
            ->with(['client', 'service', 'serviceCategory', 'payments' => fn ($query) => $query->orderBy('received_on')->orderBy('id'), 'payments.recorder'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $lanes = [];
        foreach ($appointments->groupBy(fn (Appointment $appointment) => $appointment->starts_at->toDateString()) as $day) {
            $lanes += Lanes::assign($day->mapWithKeys(fn (Appointment $appointment) => [
                $appointment->id => [
                    'start' => $this->minutes($appointment->starts_at),
                    'end' => $this->minutes($appointment->starts_at) + $appointment->duration_minutes,
                ],
            ])->all());
        }

        $timeBlocks = $this->timeBlocks($request->user()->id, $first, $dayCount);

        return Inertia::render('appointments/index', [
            'view' => $view,
            'date' => $date->toDateString(),
            'today' => CarbonImmutable::now()->toDateString(),
            'days' => collect(range(0, $dayCount - 1))->map(fn (int $offset) => $first->addDays($offset)->toDateString())->all(),
            'appointments' => $appointments->map(fn (Appointment $appointment) => $this->rows->gridRow(
                $appointment,
                $lanes[$appointment->id]['lane'],
                $lanes[$appointment->id]['lanes'],
            ))->values(),
            // Minutes since midnight where the grid starts. Every day ends at midnight.
            'grid_start' => $this->gridStart->start(
                $appointments->map(fn (Appointment $appointment) => $this->minutes($appointment->starts_at))->all(),
                $timeBlocks,
            ),
            // A new Appointment starts at morning opening.
            'default_start_time' => Setting::current()->opening_time,
            // The grey time outside Client hours, per shown day. The page only paints it.
            'grey_ranges' => $this->greyTime->forDays($first, $dayCount),
            'time_blocks' => $timeBlocks,
            'clients' => Client::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'phone', 'colour_formula']),
            'services' => $this->services(),
            // The history's "Nova marcação" opens booking for this Client.
            'book_client' => Client::query()->whereKey($request->integer('client'))->value('id'),
            // The Dashboard's "Nova marcação" (`?new=1`) opens booking with no Client chosen.
            'book_new' => $request->boolean('new'),
        ]);
    }

    /** Books an Appointment for the logged-in Staff member (see the BookingService). */
    public function store(AppointmentRequest $request): RedirectResponse
    {
        $appointment = $this->booking->book(
            by: $request->user(),
            service: Service::query()->findOrFail($request->integer('service_id')),
            startsAt: $request->startsAt(),
            duration: $request->duration(),
            price: $request->price(),
            clientId: $request->filled('client_id') ? $request->integer('client_id') : null,
            newClientName: $request->string('new_client_name')->toString(),
            newClientPhone: $request->nullableText('new_client_phone'),
            colourFormula: $request->nullableText('colour_formula'),
            notes: $request->nullableText('notes'),
        );

        return $this->backWithNext($appointment);
    }

    public function update(AppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $startsAt = $request->startsAt();
        $duration = (int) $request->duration();

        $serviceId = $request->integer('service_id');

        // Price, duration and Hourly rate stay as copied unless edited here. The
        // category follows the Service only when the Service itself changes.
        $appointment->update([
            'service_id' => $serviceId,
            'service_category_id' => $this->booking->categoryAfterEdit($appointment, $serviceId),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($duration),
            'duration_minutes' => $duration,
            'price' => (int) $request->price(),
            'colour_formula' => $request->nullableText('colour_formula'),
            'notes' => $request->nullableText('notes'),
        ]);

        return $this->backWithNext($appointment);
    }

    /** "+ Adicionar serviço" continues for the same Client when this Appointment ends, if the day has room. */
    private function backWithNext(Appointment $appointment): RedirectResponse
    {
        $next = $this->booking->nextAppointment($appointment);

        return $next === null ? back() : back()->with('booked', $next);
    }

    public function status(AppointmentStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->statusDesk->change($appointment, $request->string('status')->toString(), $request->user());

        return back();
    }

    /**
     * The Staff member's Time blocks, one entry per visible day they cover,
     * clipped to that day. A block over several days appears on each.
     *
     * @return list<array{id: int, date: string, start: int, duration_minutes: int, reason: string|null, all_day: bool, start_date: string, start_time: string, end_date: string, end_time: string}>
     */
    private function timeBlocks(int $userId, CarbonImmutable $first, int $dayCount): array
    {
        $end = $first->addDays($dayCount);
        $blocks = TimeBlock::query()
            ->where('user_id', $userId)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $first)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $segments = [];
        foreach ($blocks as $block) {
            $starts = CarbonImmutable::instance($block->starts_at);
            $ends = CarbonImmutable::instance($block->ends_at);
            // A timed block ending at midnight is reported as ending at 23:59 on its own day, the latest time the form can hold.
            // The grid still draws it to midnight, from its real end.
            $endsAtMidnight = ! $block->isWholeDay() && $ends->isStartOfDay();

            for ($offset = 0; $offset < $dayCount; $offset++) {
                $dayStart = $first->addDays($offset);
                $dayEnd = $dayStart->addDay();

                if ($starts >= $dayEnd || $ends <= $dayStart) {
                    continue;
                }

                $from = $starts > $dayStart ? $starts : $dayStart;
                $to = $ends < $dayEnd ? $ends : $dayEnd;
                $start = $this->minutes($from);

                $segments[] = [
                    'id' => $block->id,
                    'date' => $dayStart->toDateString(),
                    'start' => $start,
                    'duration_minutes' => (int) $from->diffInMinutes($to),
                    'reason' => $block->reason,
                    'all_day' => $block->isWholeDay(),
                    'start_date' => $starts->toDateString(),
                    'start_time' => $starts->format('H:i'),
                    // A whole-day block ends at midnight: the last day is the one before.
                    'end_date' => (($block->isWholeDay() || $endsAtMidnight) ? $ends->subDay() : $ends)->toDateString(),
                    'end_time' => $endsAtMidnight ? '23:59' : $ends->format('H:i'),
                ];
            }
        }

        return $segments;
    }

    private function date(string $typed): CarbonImmutable
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $typed) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $typed, config('app.timezone'))
            : false;

        return ($date instanceof CarbonImmutable && $date->toDateString() === $typed ? $date : CarbonImmutable::now())->startOfDay();
    }

    private function minutes(CarbonInterface $time): int
    {
        return $time->hour * 60 + $time->minute;
    }

    /**
     * Services open for booking, with what the form copies from them and the
     * name of their category (archived categories included), loaded in one
     * query. An archived Service stays out of the list.
     *
     * @return list<array<string, mixed>>
     */
    private function services(): array
    {
        return Service::query()->with('category')->orderBy('name')->get()->map(fn (Service $service) => [
            'id' => $service->id,
            'name' => $service->name,
            'category_name' => $service->category->name,
            'duration_minutes' => $service->duration_minutes,
            'price' => Format::moneyInput($service->price),
            'uses_colour_formula' => $service->uses_colour_formula,
        ])->all();
    }
}
