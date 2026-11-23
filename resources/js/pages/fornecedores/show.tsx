import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">{supplier.name}</h1>
                        <p className="text-sm text-neutral-600">
                            {[supplier.phone, supplier.email, supplier.nif && `NIF ${supplier.nif}`].filter(Boolean).join(' · ')}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="secondary">
                            <Link href={`/fornecedores/${supplier.id}/edit`}>Editar</Link>
                        </Button>
                        <Button asChild>
                            <Link href={`/compras/create?fornecedor=${supplier.id}`}>Nova compra</Link>
                        </Button>
                    </div>
                </div>

                <section className="space-y-2">
                    <h2 className="font-medium">Compras</h2>

                    {purchases.length === 0 ? (
                        <p className="text-sm text-neutral-600">Ainda não há compras a este fornecedor.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-neutral-50 text-neutral-600">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Data</th>
                                        <th className="px-4 py-2 font-medium">Total</th>
                                        <th className="px-4 py-2 font-medium">Estado</th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {purchases.map((purchase) => (
                                        <tr key={purchase.id} className="border-b last:border-0">
                                            <td className="px-4 py-2">{purchase.date}</td>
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
                </section>
            </div>
        </AppLayout>
    );
}
