import { StatusPill } from '@/components/status-pill';
import { StockHeader, type StockSummaryData } from '@/components/stock-header';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginator } from '@/types';
import { Head, Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Compras', href: '/purchases' }];

interface PurchaseRow {
    id: number;
    date: string;
    supplier: string;
    status: 'under_review' | 'confirmed';
    lines: number;
    total: string;
}

const filters = [
    { value: '', label: 'Todas' },
    { value: 'under_review', label: 'Em revisão' },
    { value: 'confirmed', label: 'Confirmadas' },
];

export default function PurchasesIndex({
    purchases,
    status,
    under_review_count,
    summary,
}: {
    purchases: Paginator<PurchaseRow>;
    status: string;
    under_review_count: number;
    summary: StockSummaryData;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Compras" />

            <StockHeader summary={summary} active="/purchases" />

            <TableCard
                paginator={purchases}
                toolbar={
                    <div className="flex flex-wrap items-center gap-2">
                        {filters.map((filter) => (
                            <Button key={filter.value} asChild variant={status === filter.value ? 'default' : 'outline'} size="sm">
                                <Link href={filter.value ? `/purchases?status=${filter.value}` : '/purchases'} preserveScroll>
                                    {filter.label}
                                </Link>
                            </Button>
                        ))}
                        {under_review_count > 0 && (
                            <span className="text-muted-foreground ml-2 text-xs">
                                {under_review_count} {under_review_count === 1 ? 'compra em revisão' : 'compras em revisão'}
                            </span>
                        )}
                    </div>
                }
            >
                {purchases.data.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-6 text-sm">Ainda não há compras.</p>
                ) : (
                    <table>
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Fornecedor</th>
                                <th>Linhas</th>
                                <th className="text-right">Total</th>
                                <th>Estado</th>
                                <th>
                                    <span className="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {purchases.data.map((purchase) => (
                                <tr key={purchase.id}>
                                    <td>
                                        <Link href={`/purchases/${purchase.id}`}>{purchase.date}</Link>
                                    </td>
                                    <td>
                                        <strong>{purchase.supplier}</strong>
                                    </td>
                                    <td>{purchase.lines}</td>
                                    <td className="text-right">{purchase.total}</td>
                                    <td>
                                        <StatusPill status={purchase.status === 'under_review' ? 'under_review' : 'confirmed'} />
                                    </td>
                                    <td className="text-right">
                                        <RowMenu label={`Ações da compra de ${purchase.date}`}>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/purchases/${purchase.id}`}>Ver</Link>
                                            </DropdownMenuItem>
                                        </RowMenu>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </TableCard>
        </AppLayout>
    );
}
