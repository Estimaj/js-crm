import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Fornecedores', href: '/fornecedores' }];

interface SupplierRow {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    nif: string | null;
}

export default function FornecedoresIndex({ suppliers }: { suppliers: SupplierRow[] }) {
    const archive = (supplier: SupplierRow) => {
        if (window.confirm(`Arquivar "${supplier.name}"? Deixa de aparecer na lista, mas as compras são mantidas.`)) {
            router.delete(`/fornecedores/${supplier.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Fornecedores" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Fornecedores</h1>
                    <Button asChild>
                        <Link href="/fornecedores/create">Novo fornecedor</Link>
                    </Button>
                </div>

                {suppliers.length === 0 ? (
                    <p className="text-sm text-neutral-600">Ainda não há fornecedores.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-neutral-50 text-neutral-600">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Nome</th>
                                    <th className="px-4 py-2 font-medium">Telefone</th>
                                    <th className="px-4 py-2 font-medium">Email</th>
                                    <th className="px-4 py-2 font-medium">NIF</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {suppliers.map((supplier) => (
                                    <tr key={supplier.id} className="border-b last:border-0">
                                        <td className="px-4 py-2 font-medium">
                                            <Link href={`/fornecedores/${supplier.id}`} className="underline">
                                                {supplier.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-2">{supplier.phone}</td>
                                        <td className="px-4 py-2">{supplier.email}</td>
                                        <td className="px-4 py-2">{supplier.nif}</td>
                                        <td className="px-4 py-2 text-right">
                                            <Button asChild variant="ghost" size="sm">
                                                <Link href={`/fornecedores/${supplier.id}/edit`}>Editar</Link>
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => archive(supplier)}>
                                                Arquivar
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
