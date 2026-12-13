import { DateRangePicker } from '@/components/date-range-picker';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { TableCard } from '@/components/table-card';
import AppLayout from '@/layouts/app-layout';
import { type DateRange } from '@/lib/date-range';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { PiggyBank, Receipt, Wallet } from 'lucide-react';
import { Fragment } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Relatórios', href: '/reports' }];

type Line = { description: string; amount: string; percent: string };
type Section = Line & { key: string; rows: Line[] };
type ServiceLine = { name: string; revenue: string; share: string; cost: string; margin: string };
type ServiceRow = ServiceLine & { services: ServiceLine[] };

export default function Reports({
    range,
    partial,
    cards,
    sections,
    services,
    vat,
}: {
    range: DateRange;
    partial: boolean;
    cards: { revenue: Line; expenses: Line; profit: Line };
    sections: Section[];
    services: ServiceRow[];
    vat: { sales: string; costs: string; difference: string; payable: boolean };
}) {
    const pick = (next: DateRange) => {
        router.get('/reports', { start: next.from, end: next.to }, { preserveScroll: true, preserveState: true });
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
                <TableCard scrollable>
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

            <div className="mt-6" data-section="services">
                <TableCard scrollable>
                    <table>
                        <thead>
                            <tr>
                                <th>Serviços</th>
                                <th className="text-right">Faturação</th>
                                <th className="hidden text-right sm:table-cell">% da faturação</th>
                                <th className="hidden text-right sm:table-cell">Custo da visita</th>
                                <th className="hidden text-right sm:table-cell">Margem da visita</th>
                            </tr>
                        </thead>
                        <tbody>
                            {services.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground">
                                        Sem visitas concluídas neste período.
                                    </td>
                                </tr>
                            )}
                            {services.map((row, index) => (
                                <Fragment key={index}>
                                    <ServiceTableRow line={row} strong />
                                    {row.services.map((service, serviceIndex) => (
                                        <ServiceTableRow key={serviceIndex} line={service} />
                                    ))}
                                </Fragment>
                            ))}
                        </tbody>
                    </table>
                </TableCard>
            </div>

            <div className="mt-6" data-section="vat">
                <TableCard scrollable>
                    <table>
                        <thead>
                            <tr>
                                <th>IVA (referência)</th>
                                <th className="text-right">Valor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td className="pl-8">IVA nas vendas</td>
                                <td className="text-right">{vat.sales}</td>
                            </tr>
                            <tr>
                                <td className="pl-8">IVA nas despesas e compras</td>
                                <td className="text-right">{vat.costs}</td>
                            </tr>
                            <tr data-section="vat-total">
                                <td>
                                    <strong>Diferença</strong>
                                    {vat.payable && (
                                        <span className="ml-2 rounded bg-[#f4eee8] px-2 py-0.5 text-xs font-semibold text-[#7b5f46]">a pagar</span>
                                    )}
                                </td>
                                <td className="text-right">
                                    <strong>{vat.difference}</strong>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </TableCard>
                <p className="text-muted-foreground mt-2 text-xs">
                    Valores de referência. Confirme com o seu contabilista antes de os usar em qualquer declaração.
                </p>
            </div>
        </AppLayout>
    );
}

function ServiceTableRow({ line, strong = false }: { line: ServiceLine; strong?: boolean }) {
    const Name = strong ? 'strong' : 'span';

    return (
        <tr>
            <td className={strong ? undefined : '!pl-8'}>
                <Name>{line.name}</Name>
                {(line.revenue !== '—' || line.cost !== '—') && (
                    <span className="text-muted-foreground block text-xs whitespace-normal sm:hidden">
                        {line.share} · Custo {line.cost} · Margem {line.margin}
                    </span>
                )}
            </td>
            <td className="text-right">{line.revenue}</td>
            <td className="hidden text-right sm:table-cell">{line.share}</td>
            <td className="hidden text-right sm:table-cell">{line.cost}</td>
            <td className="hidden text-right sm:table-cell">{line.margin}</td>
        </tr>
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
