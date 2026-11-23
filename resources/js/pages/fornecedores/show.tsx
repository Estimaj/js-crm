import { PageHeader } from '@/components/page-header';
import { Panel } from '@/components/panel';
import { StatusPill } from '@/components/status-pill';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface SupplierDetail {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    nif: string | null;
}

interface PurchaseRow {
    id: number;
    date: string;
    status: 'under_review' | 'confirmed';
    total: string;
}

export default function FornecedoresShow({ supplier, purchases }: { supplier: SupplierDetail; purchases: PurchaseRow[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Fornecedores', href: '/fornecedores' },
        { title: supplier.name, href: `/fornecedores/${supplier.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={supplier.name} />

            <PageHeader
                label="Parceiros do salão"
                title={supplier.name}
                subtitle={[supplier.phone, supplier.email, supplier.nif && `NIF ${supplier.nif}`].filter(Boolean).join(' · ') || undefined}
            >
                <Button asChild variant="outline">
                    <Link href={`/fornecedores/${supplier.id}/edit`}>Editar</Link>
                </Button>
                <Button asChild>
                    <Link href={`/compras/create?fornecedor=${supplier.id}`}>Nova compra</Link>
                </Button>
            </PageHeader>

            {purchases.length === 0 ? (
                <Panel title="Compras">
                    <p className="text-muted-foreground text-sm">Ainda não há compras a este fornecedor.</p>
                </Panel>
            ) : (
                <>
                    <h2 className="mb-2 text-sm font-semibold text-[#473a31]">Compras</h2>
                    <TableCard>
                        <table>
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Total</th>
                                    <th>Estado</th>
                                    <th>
                                        <span className="sr-only">Ações</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchases.map((purchase) => (
                                    <tr key={purchase.id}>
                                        <td>{purchase.date}</td>
                                        <td>{purchase.total}</td>
                                        <td>
                                            <StatusPill status={purchase.status === 'under_review' ? 'under_review' : 'confirmed'} />
                                        </td>
                                        <td className="text-right">
                                            <RowMenu label={`Ações da compra de ${purchase.date}`}>
                                                <DropdownMenuItem asChild>
                                                    <Link href={`/compras/${purchase.id}`}>Ver</Link>
                                                </DropdownMenuItem>
                                            </RowMenu>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </TableCard>
                </>
            )}
        </AppLayout>
    );
}
