<?php

namespace App\Http\Controllers;

use App\Enums\AgendaView;
use App\Enums\AppointmentStatus;
use App\Http\Requests\AppointmentRequest;
use App\Http\Requests\AppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TimeBlock;
use App\Services\Agenda\StatusDesk;
use App\Support\Format;
use App\Support\Lanes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The logged-in Staff member's own Appointments, in a day or week grid.
 */
class AgendaController extends Controller
{
    public function __construct(private readonly StatusDesk $statusDesk) {}

    public function index(Request $request): Response
    {
        $view = AgendaView::tryFrom($request->string('view')->toString()) ?? AgendaView::Week;
        $date = $this->date($request->string('date')->toString());
        $first = $view === AgendaView::Week ? $date->startOfWeek() : $date;
        $dayCount = $view === AgendaView::Week ? 7 : 1;

        $appointments = Appointment::query()
            ->where('user_id', $request->user()->id)
            ->where('starts_at', '>=', $first)
            ->where('starts_at', '<', $first->addDays($dayCount))
            ->with(['client', 'service', 'payments' => fn ($query) => $query->orderBy('received_on')->orderBy('id'), 'payments.recorder'])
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

        return Inertia::render('agenda', [
            'view' => $view,
            'date' => $date->toDateString(),
            'today' => CarbonImmutable::now()->toDateString(),
            'days' => collect(range(0, $dayCount - 1))->map(fn (int $offset) => $first->addDays($offset)->toDateString())->all(),
            'appointments' => $appointments->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'date' => $appointment->starts_at->toDateString(),
                'start' => $this->minutes($appointment->starts_at),
                'duration_minutes' => $appointment->duration_minutes,
                'lane' => $lanes[$appointment->id]['lane'],
                'lanes' => $lanes[$appointment->id]['lanes'],
                'status' => $appointment->status,
                'client_id' => $appointment->client_id,
                'client_name' => $appointment->client->name,
                'service_id' => $appointment->service_id,
                'service_name' => $appointment->service->name,
                'time' => $appointment->starts_at->format('H:i'),
                'price' => Format::moneyInput($appointment->price),
                'price_label' => Format::money($appointment->price),
                'uses_colour_formula' => $appointment->service->uses_colour_formula,
                'colour_formula' => $appointment->colour_formula,
                'notes' => $appointment->notes,
                'payments' => $appointment->payments->map(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'amount_label' => Format::money($payment->amount),
                    'method' => $payment->method,
                    'received_on' => Format::date($payment->received_on),
                    'recorded_by' => $payment->recorder->name,
                ])->values(),
                'outstanding' => Format::moneyInput(max(0, $appointment->outstandingBalance())),
                'outstanding_label' => Format::money(max(0, $appointment->outstandingBalance())),
                'is_paid' => $appointment->outstandingBalance() <= 0,
            ])->values(),
            'time_blocks' => $this->timeBlocks($request->user()->id, $first, $dayCount),
            'clients' => Client::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'phone', 'colour_formula']),
            'services' => $this->services(),
            // The Ficha's "Nova marcação" opens booking for this Client.
            'book_client' => Client::query()->whereKey($request->integer('client'))->value('id'),
            // The Dashboard's "Nova marcação" (`?nova=1`) opens booking with no Client chosen.
            'book_new' => $request->boolean('nova'),
        ]);
    }

    /**
     * Books an Appointment for the logged-in Staff member. It starts Pending
     * and copies the Service's price and duration and the current Hourly rate.
     */
    public function store(AppointmentRequest $request): RedirectResponse
    {
        $service = Service::query()->findOrFail($request->integer('service_id'));
        $startsAt = $request->startsAt();
        $duration = $request->duration() ?? $service->duration_minutes;

        $appointment = DB::transaction(function () use ($request, $service, $startsAt, $duration): Appointment {
            $client = $request->filled('client_id')
                ? Client::query()->findOrFail($request->integer('client_id'))
                : Client::query()->create([
                    'name' => trim($request->string('new_client_name')->toString()),
                    'phone' => $request->nullableText('new_client_phone'),
                ]);

            return Appointment::query()->create([
                'client_id' => $client->id,
                'user_id' => $request->user()->id,
                'service_id' => $service->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($duration),
                'status' => AppointmentStatus::Pending->value,
                'price' => $request->price() ?? $service->price,
                'duration_minutes' => $duration,
                'hourly_rate' => Setting::current()->hourly_rate,
                // Left blank, a Service that uses it starts with the Client colour formula.
                'colour_formula' => $request->nullableText('colour_formula')
                    ?? ($service->uses_colour_formula ? $client->colour_formula : null),
                'notes' => $request->nullableText('notes'),
            ]);
        });

        // An Appointment ending at 24:00 leaves no room on the Agenda's day to continue.
        if (! $appointment->ends_at->isSameDay($appointment->starts_at)) {
            return back();
        }

        // "+ Adicionar serviço" continues for the same Client when this one ends.
        return back()->with('booked', [
            'client_id' => $appointment->client_id,
            'date' => $appointment->ends_at->toDateString(),
            'start_time' => $appointment->ends_at->format('H:i'),
        ]);
    }

    public function update(AppointmentRequest $request, Appointment $marcacao): RedirectResponse
    {
        $startsAt = $request->startsAt();
        $duration = (int) $request->duration();

        // Price, duration and Hourly rate stay as copied unless edited here.
        $marcacao->update([
            'service_id' => $request->integer('service_id'),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($duration),
            'duration_minutes' => $duration,
            'price' => (int) $request->price(),
            'colour_formula' => $request->nullableText('colour_formula'),
            'notes' => $request->nullableText('notes'),
        ]);

        return back();
    }

    public function status(AppointmentStatusRequest $request, Appointment $marcacao): RedirectResponse
    {
        $this->statusDesk->change($marcacao, $request->string('status')->toString(), $request->user());

        return back();
    }

    /**
     * The Staff member's Time blocks, one entry per visible day they cover,
     * clipped to that day. A block over several days appears on each.
     *
     * @return list<array<string, mixed>>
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
                    'end_date' => ($block->isWholeDay() ? $ends->subDay() : $ends)->toDateString(),
                    'end_time' => $ends->format('H:i'),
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
     * Services open for booking, with what the form copies from them. An
     * archived Service stays out of the list.
     *
     * @return list<array<string, mixed>>
     */
    private function services(): array
    {
        return Service::query()->orderBy('name')->get()->map(fn (Service $service) => [
            'id' => $service->id,
            'name' => $service->name,
            'duration_minutes' => $service->duration_minutes,
            'price' => Format::moneyInput($service->price),
            'uses_colour_formula' => $service->uses_colour_formula,
        ])->all();
    }
}
