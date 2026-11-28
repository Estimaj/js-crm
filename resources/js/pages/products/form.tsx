import { FormActions, FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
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

export default function ProductsForm({ product }: { product: ProductValues | null }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: product?.name ?? '',
        unit: product?.unit ?? 'ml',
        content_quantity: product?.content_quantity ?? '',
        total_cost: product?.total_cost ?? '',
        minimum_quantity: product?.minimum_quantity ?? '',
    });

    const title = product ? 'Editar produto' : 'Novo produto';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Stock e Material', href: '/products' },
        { title, href: product ? `/products/${product.id}/edit` : '/products/create' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (product) {
            put(`/products/${product.id}`);
        } else {
            post('/products');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <PageHeader
                label="Inventário e consumíveis"
                title={title}
                subtitle="O custo por unidade é o custo da embalagem a dividir pelo conteúdo da embalagem."
            />

            <FormCard className="max-w-xl">
                <form onSubmit={submit} className="space-y-5">
                    <FormField label="Nome" htmlFor="name">
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </FormField>

                    <FormField label="Unidade" htmlFor="unit">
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
                    </FormField>

                    <FormField label="Conteúdo da embalagem" htmlFor="content_quantity">
                        <Input
                            id="content_quantity"
                            inputMode="decimal"
                            value={data.content_quantity}
                            onChange={(e) => setData('content_quantity', e.target.value)}
                            required
                            placeholder="0"
                        />
                        <InputError message={errors.content_quantity} />
                    </FormField>

                    <FormField label="Custo da embalagem (€)" htmlFor="total_cost">
                        <Input
                            id="total_cost"
                            inputMode="decimal"
                            value={data.total_cost}
                            onChange={(e) => setData('total_cost', e.target.value)}
                            required
                            placeholder="0,00"
                        />
                        <InputError message={errors.total_cost} />
                    </FormField>

                    <FormField label="Quantidade mínima" htmlFor="minimum_quantity">
                        <Input
                            id="minimum_quantity"
                            inputMode="decimal"
                            value={data.minimum_quantity}
                            onChange={(e) => setData('minimum_quantity', e.target.value)}
                            placeholder="0"
                        />
                        <InputError message={errors.minimum_quantity} />
                    </FormField>

                    <FormActions processing={processing} cancelHref="/products" />
                </form>
            </FormCard>
        </AppLayout>
    );
}
