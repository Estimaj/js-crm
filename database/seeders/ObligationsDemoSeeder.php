<?php

namespace Database\Seeders;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use App\Models\Obligation;
use App\Support\CalendarRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Nine Obligations on business days of the current month, covering every type.
 * Those due before the cutoff are done; the rest are to do. Three have no
 * amount, so they show as still to be confirmed. Amounts are in thousandths
 * (ADR 0002). Called by DemoSeeder.
 */
class ObligationsDemoSeeder extends Seeder
{
    /** @var list<array{ObligationType, string, int|null}> Type, description, amount in thousandths. */
    private const OBLIGATIONS = [
        [ObligationType::SocialSecurity, 'Declaração de remunerações', 412_000],
        [ObligationType::Irs, 'Retenções na fonte do mês anterior', 96_500],
        [ObligationType::Other, 'Renovação do seguro do espaço', 210_000],
        [ObligationType::Iva, 'IVA do mês anterior', 1_184_000],
        [ObligationType::Other, 'Taxa de licença municipal', 120_000],
        [ObligationType::Iva, 'Declaração periódica de IVA', 1_320_000],
        // The last three have no amount yet: they fall late in the month, so they are to do.
        [ObligationType::SocialSecurity, 'Contribuições da sócia-gerente', null],
        [ObligationType::Irs, 'Pagamento por conta', null],
        [ObligationType::Other, 'Entrega da declaração de rendimentos', null],
    ];

    public function run(): void
    {
        $calendar = CalendarRules::runningOn();
        $days = $this->businessDaysOfMonth($calendar);
        $count = count(self::OBLIGATIONS);

        foreach (self::OBLIGATIONS as $index => [$type, $description, $amount]) {
            $date = $days[intdiv($index * count($days), $count)];

            Obligation::create([
                'type' => $type,
                'description' => $description,
                'due_date' => $date->toDateString(),
                'amount' => $amount,
                'status' => $calendar->isBeforeCutoff($date) ? ObligationStatus::Done : ObligationStatus::Todo,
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
