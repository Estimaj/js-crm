<?php

namespace Database\Seeders;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Support\CalendarRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Nine Expenses on business days of the current month, across the fixed,
 * variable and other kinds, with 23% or 0% VAT. Those dated before the cutoff
 * are paid, with paid_at on their own date; the rest are pending. Amounts are
 * in thousandths (ADR 0002). Called by DemoSeeder.
 */
class ExpensesDemoSeeder extends Seeder
{
    /** @var list<array{string, int, ExpenseKind, int}> Description, amount in thousandths, kind, VAT rate. */
    private const EXPENSES = [
        ['Renda do espaço', 850_000, ExpenseKind::Fixed, 23],
        ['Eletricidade', 142_500, ExpenseKind::Fixed, 23],
        ['Água', 38_000, ExpenseKind::Fixed, 0],
        ['Internet e telefone', 49_900, ExpenseKind::Fixed, 23],
        ['Software de marcações', 29_000, ExpenseKind::Fixed, 23],
        ['Lavandaria de toalhas', 64_000, ExpenseKind::Variable, 23],
        ['Publicidade nas redes sociais', 75_000, ExpenseKind::Variable, 23],
        ['Taxa de licença municipal', 120_000, ExpenseKind::Other, 0],
        ['Reparação do secador', 45_000, ExpenseKind::Other, 23],
    ];

    public function run(): void
    {
        $calendar = CalendarRules::runningOn();
        $days = $this->businessDaysOfMonth($calendar);
        $count = count(self::EXPENSES);

        foreach (self::EXPENSES as $index => [$description, $amount, $kind, $vatRate]) {
            $date = $days[intdiv($index * count($days), $count)];
            $paid = $calendar->isBeforeCutoff($date);

            Expense::create([
                'description' => $description,
                'amount' => $amount,
                'date' => $date->toDateString(),
                'vat_rate' => $vatRate,
                'kind' => $kind,
                'status' => $paid ? ExpenseStatus::Paid : ExpenseStatus::Pending,
                'paid_at' => $paid ? $date->setTime(9, 0) : null,
            ]);
        }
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
