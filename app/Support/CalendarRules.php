<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The date rules the demo data uses: which days are business days and where
 * the cutoff falls. Business days are Monday to Friday, excluding Portuguese
 * public holidays. The cutoff is the day the seeder runs, so it is always
 * passed in or taken from today, never a fixed date.
 */
final class CalendarRules
{
    private readonly CarbonImmutable $cutoff;

    public function __construct(?CarbonInterface $runDate = null)
    {
        $this->cutoff = CarbonImmutable::instance($runDate ?? CarbonImmutable::today())->startOfDay();
    }

    public static function runningOn(?CarbonInterface $runDate = null): self
    {
        return new self($runDate);
    }

    /** The run day: the first day that counts as "from the cutoff on". */
    public function cutoff(): CarbonImmutable
    {
        return $this->cutoff;
    }

    public function isBeforeCutoff(CarbonInterface $date): bool
    {
        return $date->toDateString() < $this->cutoff->toDateString();
    }

    public function isFromCutoffOn(CarbonInterface $date): bool
    {
        return ! $this->isBeforeCutoff($date);
    }

    public function isBusinessDay(CarbonInterface $date): bool
    {
        return ! $date->isWeekend() && ! $this->isHoliday($date);
    }

    public function isHoliday(CarbonInterface $date): bool
    {
        return in_array($date->format('m-d'), self::fixedHolidaysOf($date->year), true)
            || in_array($date->toDateString(), self::easterHolidaysOf($date->year), true);
    }

    /**
     * The next business day strictly after the given date.
     */
    public function nextBusinessDay(CarbonInterface $date): CarbonImmutable
    {
        $next = CarbonImmutable::instance($date)->startOfDay()->addDay();

        while (! $this->isBusinessDay($next)) {
            $next = $next->addDay();
        }

        return $next;
    }

    /**
     * The business day that many business days from the cutoff. From the
     * cutoff on, 0 is the first business day on or after the cutoff and 1 the
     * one after it. Before the cutoff, -1 is the last business day strictly
     * before it and -2 the one before that. So a negative offset is always
     * before the cutoff and a non-negative one never is.
     */
    public function businessDayFromCutoff(int $offset): CarbonImmutable
    {
        $step = $offset < 0 ? -1 : 1;
        $day = $offset < 0 ? $this->cutoff->subDay() : $this->cutoff;
        $skip = $offset < 0 ? -$offset - 1 : $offset;

        for (; ; $day = $day->addDays($step)) {
            if ($this->isBusinessDay($day) && $skip-- === 0) {
                return $day;
            }
        }
    }

    /**
     * Fixed holidays as month-day strings. 5 October, 1 November and
     * 1 December were suspended from 2013 to 2015.
     *
     * @return list<string>
     */
    private static function fixedHolidaysOf(int $year): array
    {
        $holidays = ['01-01', '04-25', '05-01', '06-10', '08-15', '12-08', '12-25'];

        if (! self::isSuspensionYear($year)) {
            array_push($holidays, '10-05', '11-01', '12-01');
        }

        return $holidays;
    }

    /**
     * Easter-based holidays as full dates: Good Friday, Easter Sunday and,
     * outside the 2013 to 2015 suspension, Corpus Christi (Easter + 60 days).
     *
     * @return list<string>
     */
    private static function easterHolidaysOf(int $year): array
    {
        $easter = self::easterSunday($year);

        $dates = [
            $easter->subDays(2)->toDateString(),
            $easter->toDateString(),
        ];

        if (! self::isSuspensionYear($year)) {
            $dates[] = $easter->addDays(60)->toDateString();
        }

        return $dates;
    }

    private static function isSuspensionYear(int $year): bool
    {
        return $year >= 2013 && $year <= 2015;
    }

    /**
     * Easter Sunday by the anonymous Gregorian algorithm (Meeus/Jones/Butcher).
     */
    private static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
