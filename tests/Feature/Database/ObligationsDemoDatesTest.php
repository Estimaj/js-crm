<?php

namespace Tests\Feature\Database;

use App\Enums\ObligationStatus;
use App\Models\Obligation;
use App\Support\CalendarRules;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ObligationsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The demo Obligations must give a reviewer every state to work with whatever
 * day the demo is loaded on: to-do Obligations that have an amount, a done one
 * that has an amount, and the ones still to be confirmed. Each run date is
 * pinned with Carbon's test time, which is what CalendarRules reads when it is
 * given no run date, and checked against CalendarRules for that same date.
 */
class ObligationsDemoDatesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function runDates(): array
    {
        return [
            'first business day of a month' => ['2026-06-01'],
            'first business day after a month that starts on a holiday' => ['2026-11-02'],
            'middle of a month' => ['2026-06-15'],
            'the date the end-to-end test freezes' => ['2026-11-18'],
            'last business day of a month, a Monday' => ['2026-11-30'],
            'last business day of a month, a Friday' => ['2026-07-31'],
            'last day of a month, a Saturday' => ['2026-10-31'],
            'last day of a year' => ['2026-12-31'],
            'first day of a year, a holiday' => ['2027-01-01'],
            'Good Friday' => ['2026-04-03'],
            'Monday after Easter' => ['2026-04-06'],
            'Corpus Christi' => ['2026-06-04'],
            'Restoration of Independence' => ['2026-12-01'],
            'Immaculate Conception' => ['2026-12-08'],
            'a Sunday' => ['2026-11-29'],
            'a leap day' => ['2028-02-29'],
        ];
    }

    #[DataProvider('runDates')]
    public function test_the_demo_obligations_have_every_state_to_review_on_any_run_date(string $runDate): void
    {
        $this->seedObligationsOn($runDate);

        $this->assertObligationsFitTheRunDate($runDate);
    }

    public function test_the_demo_obligations_have_every_state_to_review_on_every_day_of_two_years(): void
    {
        $end = CarbonImmutable::parse('2027-12-31');

        for ($day = CarbonImmutable::parse('2026-01-01'); $day <= $end; $day = $day->addDay()) {
            Obligation::query()->delete();

            $this->seedObligationsOn($day->toDateString());

            $this->assertObligationsFitTheRunDate($day->toDateString());
        }
    }

    public function test_the_whole_demo_has_obligations_to_review_on_the_last_business_day_of_a_month(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-11-30 10:00:00');

        (new DemoSeeder)->run();

        $this->assertObligationsFitTheRunDate('2026-11-30');
    }

    public function test_the_same_run_date_gives_the_same_obligations(): void
    {
        $this->seedObligationsOn('2026-11-30');
        $first = $this->snapshot();

        Obligation::query()->delete();
        $this->seedObligationsOn('2026-11-30');

        $this->assertSame($first, $this->snapshot());
    }

    public function test_the_obligations_follow_the_run_date(): void
    {
        $this->seedObligationsOn('2026-06-15');
        $june = $this->snapshot();

        Obligation::query()->delete();
        $this->seedObligationsOn('2026-11-30');
        $november = $this->snapshot();

        $this->assertNotSame($june, $november);
        $this->assertSame(array_column($june, 'description'), array_column($november, 'description'));
        $this->assertSame(array_column($june, 'amount'), array_column($november, 'amount'));
    }

    private function seedObligationsOn(string $runDate): void
    {
        Carbon::setTestNow($runDate.' 10:00:00');

        (new ObligationsDemoSeeder)->run();
    }

    private function assertObligationsFitTheRunDate(string $runDate): void
    {
        $calendar = CalendarRules::runningOn(CarbonImmutable::parse($runDate));
        $obligations = Obligation::orderBy('id')->get();

        $this->assertCount(9, $obligations, $runDate);
        $this->assertEqualsCanonicalizing(
            ['irs', 'iva', 'other', 'social_security'],
            $obligations->map(fn (Obligation $o) => $o->type->value)->unique()->values()->all(),
            $runDate,
        );

        foreach ($obligations as $obligation) {
            $this->assertTrue($calendar->isBusinessDay($obligation->due_date), $runDate.' '.$obligation->description);
            $this->assertSame(
                $calendar->isBeforeCutoff($obligation->due_date) ? ObligationStatus::Done : ObligationStatus::Todo,
                $obligation->status,
                $runDate.' '.$obligation->description,
            );
            $this->assertLessThanOrEqual(30, $calendar->cutoff()->diffInDays($obligation->due_date, true), $runDate.' '.$obligation->description);
        }

        $withAmount = $obligations->whereNotNull('amount');
        $todoWithAmount = $withAmount->filter(fn (Obligation $o) => $o->status === ObligationStatus::Todo);
        $doneWithAmount = $withAmount->filter(fn (Obligation $o) => $o->status === ObligationStatus::Done);
        $unconfirmed = $obligations->whereNull('amount');

        $this->assertGreaterThanOrEqual(2, $todoWithAmount->count(), $runDate);
        $this->assertGreaterThanOrEqual(1, $doneWithAmount->count(), $runDate);
        $this->assertCount(3, $unconfirmed, $runDate);
        $this->assertSame(
            [ObligationStatus::Todo],
            $unconfirmed->map(fn (Obligation $o) => $o->status)->unique()->values()->all(),
            $runDate,
        );
    }

    /** @return list<array{string, string, int|null, string}> */
    private function snapshot(): array
    {
        return Obligation::orderBy('id')->get()
            ->map(fn (Obligation $o) => [
                'description' => $o->description,
                'amount' => $o->amount,
                'due_date' => $o->due_date->toDateString(),
                'status' => $o->status->value,
            ])
            ->all();
    }
}
