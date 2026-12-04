<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\TimeBlock;
use App\Models\User;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\StatusDeskService;
use App\Support\CalendarRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Sixty Appointments spread over the business days of the current month, and
 * three Time Blocks, all for the testing login (the only Staff member).
 *
 * Appointments before the cutoff are Completed, moving through Confirmed in
 * StatusDeskService so the Services' Products are used up through the stock
 * ledger (ADR 0003). A few of them are Cancelled or No-show instead. From the
 * cutoff on they stay scheduled: about a third Pending, the rest Confirmed.
 *
 * Each day is filled in order from the opening time, skipping over its Time
 * Block, so nothing overlaps. Needs the Clients, Services and Purchases seeders
 * and the testing login. Called by DemoSeeder.
 */
class AppointmentsDemoSeeder extends Seeder
{
    private const APPOINTMENTS = 60;

    private const OPENING_HOUR = 9;

    private const GAP_MINUTES = 15;

    /** @var list<array{int, int, int, string}> Time Block: business day index (from the end if negative), start hour, end hour, reason. */
    private const BLOCKS = [
        [2, 13, 15, 'Consulta médica'],
        [-9, 10, 12, 'Formação de coloração'],
        [-3, 14, 17, 'Assuntos pessoais'],
    ];

    public function run(): void
    {
        $calendar = CalendarRules::runningOn();
        $days = $this->businessDaysOfMonth($calendar);
        $by = User::where('email', 'test@example.com')->firstOrFail();
        $clients = Client::orderBy('id')->get();
        $services = Service::orderBy('id')->get();
        $booking = app(BookingService::class);
        $statusDesk = app(StatusDeskService::class);

        $blocks = $this->createBlocks($days, $by);
        $perDay = intdiv(self::APPOINTMENTS, count($days));
        $extra = self::APPOINTMENTS % count($days);

        $ordinal = 0;
        $past = 0;

        foreach ($days as $dayIndex => $day) {
            $cursor = $day->setTime(self::OPENING_HOUR, 0);
            $dayBlocks = $blocks[$day->toDateString()] ?? [];

            for ($i = 0; $i < $perDay + ($dayIndex < $extra ? 1 : 0); $i++) {
                $service = $services[($ordinal * 7) % $services->count()];
                $client = $clients[($ordinal * 5 + intdiv($ordinal, $clients->count())) % $clients->count()];
                $cursor = $this->clearOfBlocks($cursor, $service->duration_minutes, $dayBlocks);

                $appointment = $booking->book(
                    $by, $service, $cursor, null, null, $client->id, null, null,
                    $service->uses_colour_formula ? 'Base '.(5 + $ordinal % 4).'.'.($ordinal % 3).' + oxidante 20 vol.' : null,
                    null,
                );

                if ($calendar->isBeforeCutoff($day)) {
                    $this->settle($statusDesk, $appointment, $past++, $by);
                } elseif ($ordinal % 3 === 0) {
                    // Booking starts Confirmed, so the scheduled third is moved back to Pending.
                    $statusDesk->change($appointment, AppointmentStatus::Pending->value, $by);
                }

                $cursor = $cursor->addMinutes($service->duration_minutes + self::GAP_MINUTES);
                $ordinal++;
            }
        }
    }

    /** Most past Appointments become Visits through Confirmed; a few are Cancelled or No-show. */
    private function settle(StatusDeskService $desk, Appointment $appointment, int $past, User $by): void
    {
        $final = match (true) {
            $past % 9 === 4 => AppointmentStatus::Cancelled,
            $past % 14 === 9 => AppointmentStatus::NoShow,
            default => AppointmentStatus::Completed,
        };

        if ($final === AppointmentStatus::Completed) {
            $desk->change($appointment, AppointmentStatus::Confirmed->value, $by);
        }

        $desk->change($appointment, $final->value, $by);
    }

    /**
     * Moves the start past any Time Block it would overlap.
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $blocks
     */
    private function clearOfBlocks(CarbonImmutable $start, int $minutes, array $blocks): CarbonImmutable
    {
        foreach ($blocks as [$from, $to]) {
            if ($start < $to && $start->addMinutes($minutes) > $from) {
                $start = $to;
            }
        }

        return $start;
    }

    /**
     * @param  list<CarbonImmutable>  $days
     * @return array<string, list<array{CarbonImmutable, CarbonImmutable}>>
     */
    private function createBlocks(array $days, User $by): array
    {
        $byDay = [];

        foreach (self::BLOCKS as [$index, $startHour, $endHour, $reason]) {
            $day = $days[$index < 0 ? count($days) + $index : $index];
            $from = $day->setTime($startHour, 0);
            $to = $day->setTime($endHour, 0);

            TimeBlock::create(['user_id' => $by->id, 'starts_at' => $from, 'ends_at' => $to, 'reason' => $reason]);
            $byDay[$day->toDateString()][] = [$from, $to];
        }

        return $byDay;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function businessDaysOfMonth(CalendarRules $calendar): array
    {
        $day = $calendar->cutoff()->startOfMonth();
        $end = $calendar->cutoff()->endOfMonth();
        $days = [];

        for (; $day <= $end; $day = $day->addDay()) {
            if ($calendar->isBusinessDay($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }
}
