<?php

namespace App\Http\Controllers;

use App\Http\Requests\DateRangeRequest;
use App\Services\Business\BalanceService;
use App\Support\Format;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the Reports page for the chosen period: the balance by Expense kind with each line's
 * share of revenue. The figures come from the Balance service.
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
            'percent' => $this->share($amount, $revenue),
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
            'services' => array_map(fn (array $row) => $this->serviceLine($row['category'], $row, $revenue) + [
                'services' => array_map(fn (array $service) => $this->serviceLine($service['service'], $service, $revenue), $row['services']),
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
     * @param  array{revenue: int, cost: int, margin: int}  $figures
     * @return array{category: string, revenue: string, share: string, cost: string, margin: string}
     */
    private function serviceLine(string $name, array $figures, int $revenue): array
    {
        return [
            'category' => $name,
            'revenue' => $this->amount($figures['revenue']),
            'share' => $figures['revenue'] === 0 ? '—' : $this->share($figures['revenue'], $revenue),
            'cost' => $this->amount($figures['cost']),
            'margin' => $this->amount($figures['margin']),
        ];
    }

    /** The amount as money, or "—" when it is zero. */
    private function amount(int $amount): string
    {
        return $amount === 0 ? '—' : Format::money($amount);
    }

    /** The amount as a percentage of revenue, or "—" when revenue is zero. */
    private function share(int $amount, int $revenue): string
    {
        return $revenue === 0 ? '—' : number_format($amount * 100 / $revenue, 1, ',', '').'%';
    }
}
