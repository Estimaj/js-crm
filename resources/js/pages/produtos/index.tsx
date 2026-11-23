import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Stock e Material',
        href: '/produtos',
    },
];

interface ProductRow {
    id: number;
    name: string;
    unit: string;
    cost_per_unit: string;
    stock: string;
    minimum_quantity: string;
    low_stock: boolean;
}

export default function ProdutosIndex({ products, search }: { products: ProductRow[]; search: string }) {
    const [query, setQuery] = useState(search);

    const submitSearch: FormEventHandler = (e) => {
        e.preventDefault();

        router.get('/produtos', query.trim() === '' ? {} : { search: query }, { preserveState: true, replace: true });
    };

    const archive = (product: ProductRow) => {
        if (window.confirm(`Arquivar "${product.name}"? Deixa de aparecer na lista, mas o histórico é mantido.`)) {
            router.delete(`/produtos/${product.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stock e Material" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Produtos</h1>
                    <Button asChild>
                        <Link href="/produtos/create">Novo produto</Link>
                    </Button>
                </div>

                <form onSubmit={submitSearch} className="flex max-w-md gap-2" role="search">
                    <Input
                        type="search"
                        aria-label="Pesquisar por nome"
                        placeholder="Pesquisar por nome"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                    <Button type="submit" variant="secondary">
                        Pesquisar
                    </Button>
                </form>

                {products.length === 0 ? (
                    <p className="text-sm text-neutral-600">{search ? 'Nenhum produto encontrado.' : 'Ainda não há produtos.'}</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-neutral-50 text-neutral-600">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Nome</th>
                                    <th className="px-4 py-2 font-medium">Custo por unidade</th>
                                    <th className="px-4 py-2 font-medium">Stock atual</th>
                                    <th className="px-4 py-2 font-medium">Mínimo</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {products.map((product) => (
                                    <tr key={product.id} className="border-b last:border-0">
                                        <td className="px-4 py-2 font-medium">
                                            <Link href={`/produtos/${product.id}`} className="hover:underline">
                                                {product.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-2">{product.cost_per_unit}</td>
                                        <td className="px-4 py-2">
                                            {product.stock} {product.low_stock && <Badge variant="destructive">Stock baixo</Badge>}
                                        </td>
                                        <td className="px-4 py-2">{product.minimum_quantity}</td>
                                        <td className="px-4 py-2 text-right">
                                            <Button asChild variant="ghost" size="sm">
                                                <Link href={`/produtos/${product.id}/edit`}>Editar</Link>
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => archive(product)}>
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
