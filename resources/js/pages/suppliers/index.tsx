import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Fornecedores', href: '/suppliers' }];

interface SupplierRow {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    nif: string | null;
}

export default function SuppliersIndex({ suppliers }: { suppliers: SupplierRow[] }) {
    const { ask, errorFor, dialog } = useConfirmation();

    const archive = (supplier: SupplierRow) =>
        ask({
            key: supplier.id,
            label: 'Arquivar fornecedor',
            title: `Arquivar "${supplier.name}"?`,
            description: 'Deixa de aparecer na lista, mas as compras são mantidas.',
            confirmLabel: 'Arquivar',
            run: (callbacks) => router.delete(`/suppliers/${supplier.id}`, { ...callbacks, preserveScroll: true }),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Fornecedores" />

            <PageHeader label="Parceiros do salão" title="Fornecedores" subtitle="Mantenha os contactos e compras organizados.">
                <Button asChild>
                    <Link href="/suppliers/create">Novo fornecedor</Link>
                </Button>
            </PageHeader>

            <TableCard>
                {suppliers.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-6 text-sm">Ainda não há fornecedores.</p>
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
                                        <Link href={`/suppliers/${supplier.id}`}>
                                            <strong>{supplier.name}</strong>
                                        </Link>
                                        <InputError message={errorFor(supplier.id)} className="mt-1" />
                                    </td>
                                    <td>{supplier.phone ?? '—'}</td>
                                    <td>{supplier.email ?? '—'}</td>
                                    <td>{supplier.nif ?? '—'}</td>
                                    <td className="text-right">
                                        <RowMenu label={`Ações de ${supplier.name}`}>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/suppliers/${supplier.id}`}>Ver</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/suppliers/${supplier.id}/edit`}>Editar</Link>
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

            {dialog}
        </AppLayout>
    );
}
