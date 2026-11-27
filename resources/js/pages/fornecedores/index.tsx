import { PageHeader } from '@/components/page-header';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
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

            <PageHeader label="Parceiros do salão" title="Fornecedores" subtitle="Mantenha os contactos e compras organizados.">
                <Button asChild>
                    <Link href="/fornecedores/create">Novo fornecedor</Link>
                </Button>
            </PageHeader>

            <TableCard>
                {suppliers.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-6 text-sm">
                        Ainda não há fornecedores. Use «Novo fornecedor» para adicionar o primeiro.
                    </p>
                ) : (
                    <table>
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Telefone</th>
                                <th>Email</th>
                                <th>NIF</th>
                                <th>
                                    <span className="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {suppliers.map((supplier) => (
                                <tr key={supplier.id}>
                                    <td>
                                        <Link href={`/fornecedores/${supplier.id}`}>
                                            <strong>{supplier.name}</strong>
                                        </Link>
                                    </td>
                                    <td>{supplier.phone ?? '—'}</td>
                                    <td>{supplier.email ?? '—'}</td>
                                    <td>{supplier.nif ?? '—'}</td>
                                    <td className="text-right">
                                        <RowMenu label={`Ações de ${supplier.name}`}>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/fornecedores/${supplier.id}`}>Ver</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/fornecedores/${supplier.id}/edit`}>Editar</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => archive(supplier)}>Arquivar</DropdownMenuItem>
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
