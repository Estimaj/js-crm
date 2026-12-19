<?php

namespace App\Http\Controllers;

use App\Http\Requests\DateRangeRequest;
use App\Services\Business\BalanceService;
use App\Support\Format;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the Reports page for the chosen period: the balance by Expense kind with each line's
 * share of revenue (a number, which the page formats). The figures come from the Balance service.
 */
class ReportsController extends Controller
{
    private const GROUPS = [
        'fixed' => 'Despesas fixas',
        'variable' => 'Despesas variáveis',
        'other' => 'Outras despesas',
    ];

    public function __invoke(DateRangeRequest $request, BalanceService $balance): Response
    {
        $start = $request->start();
        $end = $request->end();
        $report = $balance->report($start, $end);
        $revenue = $report['figures']['revenue'];

        $line = fn (string $description, int $amount) => [
            'description' => $description,
            'amount' => Format::money($amount),
            'percent' => $this->percent($amount, $revenue),
        ];

        $sections = [['key' => 'revenue'] + $line('Faturação', $revenue) + ['rows' => []]];

        foreach (self::GROUPS as $kind => $label) {
            $group = $report['groups'][$kind];
            $rows = array_map(fn (array $row) => $line($row['description'], $row['amount']), $group['rows']);
            $total = $group['total'];

            if ($kind === 'variable') {
                $rows[] = $line('Compras de produtos', $report['purchases']);
                $total += $report['purchases'];
            }

            $sections[] = ['key' => $kind] + $line($label, $total) + ['rows' => $rows];
        }

        $sections[] = ['key' => 'profit'] + $line('Lucro', $report['figures']['profit']) + ['rows' => []];

        return Inertia::render('reports', [
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'partial' => $report['partial'],
            'cards' => [
                'revenue' => $line('Faturação', $revenue),
                'expenses' => $line('Despesas', $report['figures']['expenses']),
                'profit' => $line('Lucro', $report['figures']['profit']),
            ],
            'sections' => $sections,
            'services' => array_map(fn (array $row) => $this->serviceLine($row, $revenue) + [
                'services' => array_map(fn (array $service) => $this->serviceLine($service, $revenue), $row['services']),
            ], $balance->servicesByCategory($start, $end)),
            'vat' => [
                'sales' => Format::money($report['vat']['sales']),
                'costs' => Format::money($report['vat']['costs']),
                'difference' => Format::money($report['vat']['difference']),
                'payable' => $report['vat']['difference'] > 0,
            ],
        ]);
    }

    /**
     * @param  array{name: string, revenue: int, cost: int, margin: int}  $figures
     * @return array{name: string, revenue: string, percent: ?float, cost: string, margin: string}
     */
    private function serviceLine(array $figures, int $revenue): array
    {
        return [
            'name' => $figures['name'],
            'revenue' => $this->amount($figures['revenue']),
            'percent' => $figures['revenue'] === 0 ? null : $this->percent($figures['revenue'], $revenue),
            'cost' => $this->amount($figures['cost']),
            'margin' => $this->amount($figures['margin']),
        ];
    }

    /** The amount as money, or "—" when it is zero. */
    private function amount(int $amount): string
    {
        return $amount === 0 ? '—' : Format::money($amount);
    }

    /**
     * The amount's share of revenue, as a percentage rounded half up to one decimal, or null when
     * revenue is zero. It can be negative or above 100. The page formats it and draws its bar from it.
     */
    private function percent(int $amount, int $revenue): ?float
    {
        if ($revenue === 0) {
            return null;
        }

        $percent = round($amount * 100 / $revenue, 1);

        // Rounding a small negative share gives -0.0, which would print as "-0,0%".
        return $percent === 0.0 ? 0.0 : $percent;
    }
}
