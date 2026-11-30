<?php

namespace Tests\Unit;

use App\Support\CalendarRules;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CalendarRulesTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function holidays(): array
    {
        return [
            // Easter 2024 is 31 March: Good Friday 29 March, Corpus Christi 30 May.
            '2024 Good Friday' => ['2024-03-29'],
            '2024 Easter Sunday' => ['2024-03-31'],
            '2024 Corpus Christi' => ['2024-05-30'],
            // Easter 2025 is 20 April.
            '2025 Good Friday' => ['2025-04-18'],
            '2025 Corpus Christi' => ['2025-06-19'],
            // Easter 2026 is 5 April.
            '2026 Good Friday' => ['2026-04-03'],
            '2026 Corpus Christi' => ['2026-06-04'],
            // Easter 2027 is 28 March.
            '2027 Good Friday' => ['2027-03-26'],
            '2027 Corpus Christi' => ['2027-05-27'],
            '2026 New Year' => ['2026-01-01'],
            '2026 Freedom Day' => ['2026-04-25'],
            '2026 Labour Day' => ['2026-05-01'],
            '2026 Portugal Day' => ['2026-06-10'],
            '2026 Assumption' => ['2026-08-15'],
            '2026 Republic Day' => ['2026-10-05'],
            '2026 All Saints' => ['2026-11-01'],
            '2026 Restoration of Independence' => ['2026-12-01'],
            '2026 Immaculate Conception' => ['2026-12-08'],
            '2026 Christmas' => ['2026-12-25'],
        ];
    }

    #[DataProvider('holidays')]
    public function test_public_holidays_are_not_business_days(string $date): void
    {
        $rules = new CalendarRules(CarbonImmutable::parse('2026-11-28'));

        $this->assertTrue($rules->isHoliday(CarbonImmutable::parse($date)));
        $this->assertFalse($rules->isBusinessDay(CarbonImmutable::parse($date)));
    }

    public function test_weekends_are_not_business_days(): void
    {
        $rules = new CalendarRules;

        $this->assertFalse($rules->isBusinessDay(CarbonImmutable::parse('2026-11-28')));
        $this->assertFalse($rules->isBusinessDay(CarbonImmutable::parse('2026-11-29')));
    }

    public function test_ordinary_weekdays_are_business_days(): void
    {
        $rules = new CalendarRules;

        foreach (['2026-11-30', '2026-12-02', '2025-03-03', '2024-04-02'] as $date) {
            $this->assertTrue($rules->isBusinessDay(CarbonImmutable::parse($date)), $date);
        }
    }

    public function test_the_holidays_suspended_from_2013_to_2015_are_business_days_then(): void
    {
        $rules = new CalendarRules;

        // Corpus Christi 2014 (Easter 20 April), 5 Oct 2015 (Monday), 1 Nov 2013 (Friday), 1 Dec 2014 (Monday).
        foreach (['2014-06-19', '2015-10-05', '2013-11-01', '2014-12-01'] as $date) {
            $this->assertTrue($rules->isBusinessDay(CarbonImmutable::parse($date)), $date);
        }

        // Restored in 2016: 1 Nov 2016 is a Tuesday.
        $this->assertFalse($rules->isBusinessDay(CarbonImmutable::parse('2016-11-01')));
    }

    public function test_the_next_business_day_skips_weekends_and_holidays(): void
    {
        $rules = new CalendarRules;

        // Thursday before Good Friday 2026, then the weekend.
        $this->assertSame('2026-04-06', $rules->nextBusinessDay(CarbonImmutable::parse('2026-04-02'))->toDateString());
        // Monday 7 Dec 2026, then 8 Dec is a holiday.
        $this->assertSame('2026-12-09', $rules->nextBusinessDay(CarbonImmutable::parse('2026-12-07'))->toDateString());
    }

    public function test_a_business_day_from_the_cutoff_counts_business_days_each_way(): void
    {
        // Wednesday 18 Nov 2026.
        $rules = CalendarRules::runningOn(CarbonImmutable::parse('2026-11-18'));

        $this->assertSame('2026-11-18', $rules->businessDayFromCutoff(0)->toDateString());
        $this->assertSame('2026-11-19', $rules->businessDayFromCutoff(1)->toDateString());
        // 19, 20, 23, 24, 25, 26, 27, then Monday 30.
        $this->assertSame('2026-11-30', $rules->businessDayFromCutoff(8)->toDateString());
        $this->assertSame('2026-11-17', $rules->businessDayFromCutoff(-1)->toDateString());
        // 17, 16, 13, 12, 11, 10, 9, 6, then 5.
        $this->assertSame('2026-11-05', $rules->businessDayFromCutoff(-9)->toDateString());
    }

    public function test_a_business_day_from_the_cutoff_starts_at_the_next_business_day_when_the_run_date_is_not_one(): void
    {
        // Saturday 28 Nov 2026: Monday 30 is the first business day on or after it, 1 Dec is a holiday.
        $saturday = CalendarRules::runningOn(CarbonImmutable::parse('2026-11-28'));

        $this->assertSame('2026-11-30', $saturday->businessDayFromCutoff(0)->toDateString());
        $this->assertSame('2026-12-02', $saturday->businessDayFromCutoff(1)->toDateString());
        $this->assertSame('2026-11-27', $saturday->businessDayFromCutoff(-1)->toDateString());

        // Good Friday 2026 (a holiday) before Easter weekend.
        $goodFriday = CalendarRules::runningOn(CarbonImmutable::parse('2026-04-03'));

        $this->assertSame('2026-04-06', $goodFriday->businessDayFromCutoff(0)->toDateString());
        $this->assertSame('2026-04-02', $goodFriday->businessDayFromCutoff(-1)->toDateString());
        $this->assertSame('2026-04-01', $goodFriday->businessDayFromCutoff(-2)->toDateString());
    }

    public function test_a_business_day_from_the_cutoff_always_falls_on_the_right_side_of_the_cutoff(): void
    {
        for ($day = CarbonImmutable::parse('2026-01-01'); $day <= CarbonImmutable::parse('2027-12-31'); $day = $day->addDay()) {
            $rules = CalendarRules::runningOn($day);

            foreach ([-12, -9, -1] as $offset) {
                $date = $rules->businessDayFromCutoff($offset);
                $this->assertTrue($rules->isBusinessDay($date), $day->toDateString().' '.$offset);
                $this->assertTrue($rules->isBeforeCutoff($date), $day->toDateString().' '.$offset);
            }

            foreach ([0, 1, 8, 15] as $offset) {
                $date = $rules->businessDayFromCutoff($offset);
                $this->assertTrue($rules->isBusinessDay($date), $day->toDateString().' '.$offset);
                $this->assertTrue($rules->isFromCutoffOn($date), $day->toDateString().' '.$offset);
            }
        }
    }

    public function test_the_cutoff_splits_days_at_the_run_date(): void
    {
        $rules = CalendarRules::runningOn(CarbonImmutable::parse('2026-11-28 15:30'));

        $this->assertSame('2026-11-28', $rules->cutoff()->toDateString());
        $this->assertTrue($rules->isBeforeCutoff(CarbonImmutable::parse('2026-11-27 23:59')));
        $this->assertFalse($rules->isFromCutoffOn(CarbonImmutable::parse('2026-11-27')));
        $this->assertFalse($rules->isBeforeCutoff(CarbonImmutable::parse('2026-11-28 00:00')));
        $this->assertTrue($rules->isFromCutoffOn(CarbonImmutable::parse('2026-11-28 23:59')));
        $this->assertTrue($rules->isFromCutoffOn(CarbonImmutable::parse('2026-11-29')));
    }

    public function test_the_cutoff_follows_the_run_date_and_defaults_to_today(): void
    {
        $this->assertSame('2030-01-15', (new CalendarRules(CarbonImmutable::parse('2030-01-15')))->cutoff()->toDateString());
        $this->assertSame(CarbonImmutable::today()->toDateString(), (new CalendarRules)->cutoff()->toDateString());
    }
}
