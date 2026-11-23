import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Compras', href: '/compras' }];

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

export default function ComprasIndex({
    purchases,
    status,
    under_review_count,
}: {
    purchases: PurchaseRow[];
    status: string;
    under_review_count: number;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Compras" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">Compras</h1>
                        {under_review_count > 0 && (
                            <p className="text-sm text-neutral-600">
                                {under_review_count} {under_review_count === 1 ? 'compra em revisão' : 'compras em revisão'}
                            </p>
                        )}
                    </div>
                    <Button asChild>
                        <Link href="/compras/create">Nova compra</Link>
                    </Button>
                </div>

                <div className="flex gap-2">
                    {filters.map((filter) => (
                        <Button key={filter.value} asChild variant={status === filter.value ? 'default' : 'secondary'} size="sm">
                            <Link href={filter.value ? `/compras?estado=${filter.value}` : '/compras'} preserveScroll>
                                {filter.label}
                            </Link>
                        </Button>
                    ))}
                </div>

                {purchases.length === 0 ? (
                    <p className="text-sm text-neutral-600">Ainda não há compras.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-neutral-50 text-neutral-600">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Data</th>
                                    <th className="px-4 py-2 font-medium">Fornecedor</th>
                                    <th className="px-4 py-2 font-medium">Linhas</th>
                                    <th className="px-4 py-2 font-medium">Total</th>
                                    <th className="px-4 py-2 font-medium">Estado</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {purchases.map((purchase) => (
                                    <tr key={purchase.id} className="border-b last:border-0">
                                        <td className="px-4 py-2">{purchase.date}</td>
                                        <td className="px-4 py-2 font-medium">{purchase.supplier}</td>
                                        <td className="px-4 py-2">{purchase.lines}</td>
                                        <td className="px-4 py-2">{purchase.total}</td>
                                        <td className="px-4 py-2">
                                            {purchase.status === 'under_review' ? (
                                                <Badge variant="destructive">Em revisão</Badge>
                                            ) : (
                                                <Badge variant="secondary">Confirmada</Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            <Button asChild variant="ghost" size="sm">
                                                <Link href={`/compras/${purchase.id}`}>Ver</Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
