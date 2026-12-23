import InputError from '@/components/input-error';
import { StatusPill } from '@/components/status-pill';
import { StockHeader, type StockSummaryData } from '@/components/stock-header';
import { RowMenu, TableCard } from '@/components/table-card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Package } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Stock e material', href: '/products' }];

interface ProductRow {
    id: number;
    name: string;
    unit: string;
    cost_per_unit: string;
    stock: string;
    minimum_quantity: string;
    low_stock: boolean;
    last_purchase: string | null;
}

export default function ProductsIndex({ products, search, summary }: { products: Paginator<ProductRow>; search: string; summary: StockSummaryData }) {
    const [query, setQuery] = useState(search);
    const firstRenderRef = useRef(true);

    // Search as the user types; a new search goes back to the first page.
    useEffect(() => {
        if (firstRenderRef.current) {
            firstRenderRef.current = false;
            return;
        }

        const timer = setTimeout(
            () => router.get('/products', query.trim() === '' ? {} : { search: query }, { preserveState: true, preserveScroll: true, replace: true }),
            300,
        );

        return () => clearTimeout(timer);
    }, [query]);

    const { ask, errorFor, dialog } = useConfirmation();

    const archive = (product: ProductRow) =>
        ask({
            key: product.id,
            label: 'Arquivar produto',
            title: `Arquivar "${product.name}"?`,
            description: 'Deixa de aparecer na lista, mas o histórico é mantido.',
            confirmLabel: 'Arquivar',
            run: (callbacks) => router.delete(`/products/${product.id}`, { ...callbacks, preserveScroll: true }),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stock e material" />

            <StockHeader summary={summary} active="/products" />

            <TableCard search={{ value: query, onChange: setQuery, placeholder: 'Pesquisar por nome' }} paginator={products}>
                {products.data.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-6 text-sm">{search ? 'Nenhum produto encontrado.' : 'Ainda não há produtos.'}</p>
                ) : (
                    <table>
                        <thead>
                            <tr>
                                <th>Produto</th>
                                <th>Custo por unidade</th>
                                <th>Stock atual</th>
                                <th>Stock mínimo</th>
                                <th>Última compra</th>
                                <th>Estado</th>
                                <th>
                                    <span className="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {products.data.map((product) => (
                                <tr key={product.id}>
                                    <td>
                                        <Link href={`/products/${product.id}`} className="flex items-center gap-3">
                                            <span
                                                aria-hidden
                                                className="grid size-9 shrink-0 place-items-center rounded-lg border border-[#eee8e1] bg-[#f8f5f1] text-[#796250]"
                                            >
                                                <Package className="size-4" />
                                            </span>
                                            <strong>{product.name}</strong>
                                        </Link>
                                        <InputError message={errorFor(product.id)} className="mt-1" />
                                    </td>
                                    <td>{product.cost_per_unit}</td>
                                    <td>{product.stock}</td>
                                    <td>{product.minimum_quantity}</td>
                                    <td>{product.last_purchase ?? '—'}</td>
                                    <td>
                                        <StatusPill status={product.low_stock ? 'below_minimum' : 'in_stock'} />
                                    </td>
                                    <td className="text-right">
                                        <RowMenu label={`Ações de ${product.name}`}>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/products/${product.id}`}>Ver movimentos</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/products/${product.id}/edit`}>Editar</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => archive(product)}>Arquivar</DropdownMenuItem>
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
