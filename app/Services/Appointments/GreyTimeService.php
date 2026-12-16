<?php

namespace App\Services\Appointments;

use App\Enums\Weekday;
use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * The grey time on the Agenda: the time outside Client hours. The Agenda only
 * paints what this returns, and it never hides or blocks an Appointment or Time block.
 */
final class GreyTimeService
{
    /**
     * The grey minute ranges of each shown day, keyed by date (Y-m-d).
     *
     * @return array<string, list<array{start: int, end: int}>>
     */
    public function forDays(CarbonInterface $first, int $dayCount): array
    {
        $settings = Setting::current();
        $days = [];

        for ($offset = 0; $offset < $dayCount; $offset++) {
            $day = $first->addDays($offset);
            $days[$day->toDateString()] = $this->forDay($settings, $day);
        }

        return $days;
    }

    /**
     * The time outside Client hours on one day, as minute ranges since midnight:
     * before opening, over the lunch break and after closing, or the whole day
     * when the salon is closed.
     *
     * @return list<array{start: int, end: int}>
     */
    private function forDay(Setting $settings, CarbonInterface $day): array
    {
        if (! $settings->getAttribute(Setting::flag(Weekday::from($day->isoWeekday())))) {
            return [['start' => 0, 'end' => 1440]];
        }

        return array_values(array_filter([
            ['start' => 0, 'end' => $this->minutes($settings->opening_time)],
            ['start' => $this->minutes($settings->lunch_start), 'end' => $this->minutes($settings->lunch_end)],
            ['start' => $this->minutes($settings->closing_time), 'end' => 1440],
        ], fn (array $range) => $range['end'] > $range['start']));
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
