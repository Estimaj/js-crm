<?php

namespace Database\Seeders;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use App\Models\Obligation;
use App\Support\CalendarRules;
use Illuminate\Database\Seeder;

/**
 * Nine Obligations on business days around the run day, covering every type.
 * Three are due before the cutoff and are done; six are due from the cutoff on
 * and are to do. Three of those six have no amount, so they show as still to
 * be confirmed. Amounts are in thousandths (ADR 0002). None has a linked
 * Expense. Called by DemoSeeder.
 *
 * Unlike the other demo seeders, the due dates are not spread over the
 * calendar month. They sit at fixed business-day offsets from the cutoff, so
 * the split does not depend on where in the month the demo is loaded: on the
 * first business day of a month there is still a done Obligation, and on the
 * last there are still to-do ones with an amount. Early or late in a month some
 * dates therefore fall in the neighbouring month.
 */
class ObligationsDemoSeeder extends Seeder
{
    /**
     * Type, description, amount in thousandths, and the due date as business
     * days from the cutoff (see CalendarRules::businessDayFromCutoff()): negative
     * is before it, so done; zero or more is from it on, so to do.
     *
     * @var list<array{ObligationType, string, int|null, int}>
     */
    private const OBLIGATIONS = [
        [ObligationType::SocialSecurity, 'Declaração de remunerações', 412_000, -9],
        [ObligationType::Irs, 'Retenções na fonte do mês anterior', 96_500, -5],
        [ObligationType::Other, 'Renovação do seguro do espaço', 210_000, -2],
        [ObligationType::Iva, 'IVA do mês anterior', 1_184_000, 0],
        [ObligationType::Other, 'Taxa de licença municipal', 120_000, 2],
        [ObligationType::Iva, 'Declaração periódica de IVA', 1_320_000, 4],
        // The last three have no amount yet, and fall furthest ahead.
        [ObligationType::SocialSecurity, 'Contribuições da sócia-gerente', null, 6],
        [ObligationType::Irs, 'Pagamento por conta', null, 7],
        [ObligationType::Other, 'Entrega da declaração de rendimentos', null, 8],
    ];

    public function run(): void
    {
        $calendar = CalendarRules::runningOn();

        foreach (self::OBLIGATIONS as [$type, $description, $amount, $offset]) {
            $date = $calendar->businessDayFromCutoff($offset);

            Obligation::create([
                'type' => $type,
                'description' => $description,
                'due_date' => $date->toDateString(),
                'amount' => $amount,
                'status' => $calendar->isBeforeCutoff($date) ? ObligationStatus::Done : ObligationStatus::Todo,
            ]);
        }
    }
}
