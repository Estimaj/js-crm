<?php

namespace App\Services\Appointments;

use App\Models\Setting;

/**
 * Where the Agenda's grid starts: the earlier of morning opening and the
 * earliest counted item shown. The grid always ends at midnight.
 */
final class GridStartService
{
    /**
     * The start in minutes since midnight. The week view has one start for all its days.
     *
     * @param  list<int>  $itemStarts  start minutes of the counted items: every Appointment and the timed Time blocks
     */
    public function start(array $itemStarts): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', Setting::current()->opening_time));

        return min([$hours * 60 + $minutes, ...$itemStarts]);
    }
}
