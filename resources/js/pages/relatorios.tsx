import { DateRangePicker } from '@/components/date-range-picker';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { TableCard } from '@/components/table-card';
import AppLayout from '@/layouts/app-layout';
import { type DateRange } from '@/lib/date-range';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { PiggyBank, Receipt, Wallet } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Relatórios', href: '/relatorios' }];

type Line = { description: string; amount: string; percent: string };
type Section = Line & { key: string; rows: Line[] };

export default function Relatorios({
    range,
    partial,
    cards,
    sections,
}: {
    range: DateRange;
    partial: boolean;
    cards: { revenue: Line; expenses: Line; profit: Line };
    sections: Section[];
}) {
    const pick = (next: DateRange) => {
        router.get('/relatorios', { start: next.from, end: next.to }, { preserveScroll: true, preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Relatórios" />

            <PageHeader label="Negócio" title="Relatórios" subtitle="O balanço do período, com o peso de cada linha na faturação.">
                {partial && <span className="rounded bg-[#f4eee8] px-2 py-1 text-xs font-semibold text-[#7b5f46]">parcial</span>}
                <DateRangePicker value={range} onChange={pick} />
            </PageHeader>

            <div className="grid gap-4 sm:grid-cols-3">
                <NumberCard icon={Wallet} label="Faturação" value={cards.revenue.amount} />
                <NumberCard icon={Receipt} label="Despesas" value={cards.expenses.amount} footer={`${cards.expenses.percent} da faturação`} />
                <NumberCard icon={PiggyBank} label="Lucro" value={cards.profit.amount} footer={`${cards.profit.percent} da faturação`} />
            </div>

            <div className="mt-6">
                <TableCard>
                    <table>
                        <thead>
                            <tr>
                                <th>Linha</th>
                                <th className="text-right">Valor</th>
                                <th className="text-right">% da faturação</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sections.map((section) => (
                                <SectionRows key={section.key} section={section} />
                            ))}
                        </tbody>
                    </table>
                </TableCard>
            </div>
        </AppLayout>
    );
}

function SectionRows({ section }: { section: Section }) {
    return (
        <>
            <tr data-section={section.key}>
                <td>
                    <strong>{section.description}</strong>
                </td>
                <td className="text-right">
                    <strong>{section.amount}</strong>
                </td>
                <td className="text-right">{section.percent}</td>
            </tr>
            {section.rows.map((row) => (
                <tr key={row.description}>
                    <td className="pl-8">{row.description}</td>
                    <td className="text-right">{row.amount}</td>
                    <td className="text-right">{row.percent}</td>
                </tr>
            ))}
        </>
    );
}
