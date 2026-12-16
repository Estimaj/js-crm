<?php

namespace App\Services\Appointments;

use App\Models\Setting;
use App\Support\Clock;

/**
 * Where the Agenda's grid starts: the earlier of morning opening and the
 * earliest counted item shown. The grid always ends at midnight.
 *
 * Every Appointment counts, whatever its status. A Time block counts only when
 * it is timed: an all-day block, or a part lasting 24 hours, does not.
 */
final class GridStartService
{
    /**
     * The start in minutes since midnight. The week view has one start for all its days.
     *
     * @param  list<int>  $appointmentStarts  start minutes of the shown Appointments
     * @param  list<array{start: int, duration_minutes: int, all_day: bool}>  $timeBlocks  the shown Time block parts
     */
    public function start(array $appointmentStarts, array $timeBlocks): int
    {
        $blockStarts = collect($timeBlocks)
            ->reject(fn (array $block) => $block['all_day'] || $block['duration_minutes'] >= Clock::MINUTES_PER_DAY)
            ->pluck('start')
            ->all();

        return min([Clock::minutes(Setting::current()->opening_time), ...$appointmentStarts, ...$blockStarts]);
    }
}
