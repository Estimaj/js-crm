<?php

namespace App\Support;

/**
 * Times of day as minutes since midnight.
 */
final class Clock
{
    /** Minutes in a day: where the Agenda's grid ends, and the length of a whole-day Time block. */
    public const MINUTES_PER_DAY = 24 * 60;

    /** Reads an `HH:MM` text time (as the Client hours are stored) as minutes since midnight. */
    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
