import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ProductValues {
    id: number;
    name: string;
    unit: string;
    content_quantity: string;
    total_cost: string;
    minimum_quantity: string;
}

const units = [
    { value: 'g', label: 'Gramas (g)' },
    { value: 'ml', label: 'Mililitros (ml)' },
    { value: 'unit', label: 'Unidades (un)' },
];

export default function ProdutosForm({ product }: { product: ProductValues | null }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: product?.name ?? '',
        unit: product?.unit ?? 'ml',
        content_quantity: product?.content_quantity ?? '',
        total_cost: product?.total_cost ?? '',
        minimum_quantity: product?.minimum_quantity ?? '',
    });

    const title = product ? 'Editar produto' : 'Novo produto';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Stock e Material', href: '/produtos' },
        { title, href: product ? `/produtos/${product.id}/edit` : '/produtos/create' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (product) {
            put(`/produtos/${product.id}`);
        } else {
            post('/produtos');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <div className="max-w-xl space-y-6 p-4">
                <HeadingSmall title={title} description="O custo por unidade é o custo da embalagem a dividir pelo conteúdo da embalagem." />

                <form onSubmit={submit} className="space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Nome</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="unit">Unidade</Label>
                        <select
                            id="unit"
                            value={data.unit}
                            onChange={(e) => setData('unit', e.target.value)}
                            className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs"
                        >
                            {units.map((unit) => (
                                <option key={unit.value} value={unit.value}>
                                    {unit.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.unit} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="content_quantity">Conteúdo da embalagem</Label>
                        <Input
                            id="content_quantity"
                            inputMode="decimal"
                            value={data.content_quantity}
                            onChange={(e) => setData('content_quantity', e.target.value)}
                            required
                            placeholder="0"
                        />
                        <InputError message={errors.content_quantity} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="total_cost">Custo da embalagem (€)</Label>
                        <Input
                            id="total_cost"
                            inputMode="decimal"
                            value={data.total_cost}
                            onChange={(e) => setData('total_cost', e.target.value)}
                            required
                            placeholder="0,00"
                        />
                        <InputError message={errors.total_cost} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="minimum_quantity">Quantidade mínima</Label>
                        <Input
                            id="minimum_quantity"
                            inputMode="decimal"
                            value={data.minimum_quantity}
                            onChange={(e) => setData('minimum_quantity', e.target.value)}
                            placeholder="0"
                        />
                        <InputError message={errors.minimum_quantity} />
                    </div>

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>Guardar</Button>
                        <Button asChild variant="ghost">
                            <Link href="/produtos">Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
