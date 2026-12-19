import { FormActions, FormCard } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import SearchableSelect from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SelectOption } from '@/lib/option-search';
import { labourCost, margin, parsePrice, productsCost } from '@/lib/service-cost';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type LineValues = {
    product_id: number | '';
    quantity: string;
};

interface CategoryOption {
    id: number;
    name: string;
}

interface ServiceValues {
    id: number;
    service_category_id: number;
    name: string;
    description: string | null;
    duration_minutes: string;
    price: string;
    uses_colour_formula: boolean;
    products: LineValues[];
}

interface ProductOption {
    id: number;
    name: string;
    unit: string;
    cost_per_unit: number; // thousandths of a euro per base unit
}

const labelClass = 'text-muted-foreground text-xs font-bold tracking-[0.08em] uppercase';

const NBSP = String.fromCharCode(160);

// Thousandths of a euro as 1.234,50 €, rounded half away from zero to the cent.
function formatMoney(thousandths: number): string {
    const cents = Math.floor((Math.abs(thousandths) + 5) / 10);
    const euros = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2 }).format(cents / 100);

    return `${thousandths < 0 && cents > 0 ? '-' : ''}${euros}${NBSP}€`;
}

export default function ServicesForm({
    service,
    hourly_rate,
    products,
    categories,
}: {
    service: ServiceValues | null;
    hourly_rate: number;
    products: ProductOption[];
    categories: CategoryOption[];
}) {
    const emptyLine: LineValues = { product_id: '', quantity: '' };
    const { data, setData, post, put, errors, processing } = useForm<{
        service_category_id: number | '';
        name: string;
        description: string;
        duration_minutes: string;
        price: string;
        uses_colour_formula: boolean;
        products: LineValues[];
    }>({
        // A category that is archived is not offered, so the form starts with none chosen.
        service_category_id: categories.some((category) => category.id === service?.service_category_id) ? (service?.service_category_id ?? '') : '',
        name: service?.name ?? '',
        description: service?.description ?? '',
        duration_minutes: service?.duration_minutes ?? '',
        price: service?.price ?? '',
        uses_colour_formula: service?.uses_colour_formula ?? false,
        products: service?.products ?? [],
    });
    const categoryOptions: SelectOption[] = categories.map((category) => ({ value: String(category.id), label: category.name }));
    const productOptions: SelectOption[] = products.map((product) => ({ value: String(product.id), label: product.name }));
    const categoryArchived = service?.service_category_id != null && !categories.some((category) => category.id === service.service_category_id);
    const lineErrors = errors as Record<string, string | undefined>;

    const title = service ? 'Editar serviço' : 'Novo serviço';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Serviços e Preços', href: '/services' },
        { title, href: service ? `/services/${service.id}/edit` : '/services/create' },
    ];

    // Same arithmetic as the server, in integers: thousandths, rounded half up.
    const cost = productsCost(data.products, products) + labourCost(data.duration_minutes, hourly_rate);
    const estimatedMargin = margin(parsePrice(data.price), cost);

    const setLine = (index: number, values: Partial<LineValues>) =>
        setData(
            'products',
            data.products.map((line, i) => (i === index ? { ...line, ...values } : line)),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (service) {
            put(`/services/${service.id}`);
        } else {
            post('/services');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <PageHeader label="Catálogo do salão" title={title} subtitle="O custo do serviço soma os produtos usados e a duração à taxa horária." />

            <FormCard className="max-w-3xl">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid gap-2">
                        <Label className={labelClass} htmlFor="name">
                            Nome
                        </Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label className={labelClass} htmlFor="description">
                            Descrição
                        </Label>
                        <textarea
                            id="description"
                            rows={4}
                            className="rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="grid gap-2">
                        <Label className={labelClass} htmlFor="service_category_id">
                            Categoria
                        </Label>
                        <SearchableSelect
                            id="service_category_id"
                            options={categoryOptions}
                            value={data.service_category_id === '' ? '' : String(data.service_category_id)}
                            onChange={(value) => setData('service_category_id', Number(value))}
                            required
                            placeholder="Pesquisar categoria…"
                            emptyText="Nenhuma categoria encontrada."
                            label="Categoria"
                        />
                        {categoryArchived && (
                            <p className="text-muted-foreground text-sm">
                                {categories.length > 0
                                    ? 'A categoria deste serviço está arquivada. Escolha outra.'
                                    : 'A categoria deste serviço está arquivada. Crie ou restaure uma categoria.'}
                            </p>
                        )}
                        <InputError
                            message={
                                categoryArchived && data.service_category_id === '' && errors.service_category_id
                                    ? 'Escolha uma categoria ativa para guardar este serviço.'
                                    : errors.service_category_id
                            }
                        />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label className={labelClass} htmlFor="duration_minutes">
                                Duração (minutos)
                            </Label>
                            <Input
                                id="duration_minutes"
                                inputMode="numeric"
                                value={data.duration_minutes}
                                onChange={(e) => setData('duration_minutes', e.target.value)}
                                required
                            />
                            <InputError message={errors.duration_minutes} />
                        </div>

                        <div className="grid gap-2">
                            <Label className={labelClass} htmlFor="price">
                                Preço (€)
                            </Label>
                            <Input
                                id="price"
                                inputMode="decimal"
                                value={data.price}
                                onChange={(e) => setData('price', e.target.value)}
                                required
                                placeholder="0,00"
                            />
                            <InputError message={errors.price} />
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <input
                            id="uses_colour_formula"
                            type="checkbox"
                            checked={data.uses_colour_formula}
                            onChange={(e) => setData('uses_colour_formula', e.target.checked)}
                        />
                        <Label className={labelClass} htmlFor="uses_colour_formula">
                            Usa fórmula de cor
                        </Label>
                        <InputError message={errors.uses_colour_formula} />
                    </div>

                    <section className="space-y-3">
                        <h2 className="font-medium">Produtos usados</h2>
                        <InputError message={errors.products} />

                        {data.products.map((line, index) => {
                            const unit = products.find((p) => p.id === line.product_id)?.unit;

                            return (
                                <div key={index} className="grid items-end gap-3 rounded-md border p-3 sm:grid-cols-[2fr_1fr_auto]">
                                    <div className="grid gap-2">
                                        <Label className={labelClass} htmlFor={`product-${index}`}>
                                            Produto
                                        </Label>
                                        <SearchableSelect
                                            id={`product-${index}`}
                                            options={productOptions}
                                            value={line.product_id === '' ? '' : String(line.product_id)}
                                            onChange={(value) => setLine(index, { product_id: Number(value) })}
                                            required
                                            placeholder="Pesquisar produto…"
                                            emptyText="Nenhum produto encontrado."
                                            label="Produto"
                                        />
                                        <InputError message={lineErrors[`products.${index}.product_id`]} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label className={labelClass} htmlFor={`quantity-${index}`}>
                                            Quantidade{unit ? ` (${unit})` : ''}
                                        </Label>
                                        <Input
                                            id={`quantity-${index}`}
                                            inputMode="decimal"
                                            value={line.quantity}
                                            onChange={(e) => setLine(index, { quantity: e.target.value })}
                                            required
                                        />
                                        <InputError message={lineErrors[`products.${index}.quantity`]} />
                                    </div>

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            setData(
                                                'products',
                                                data.products.filter((_, i) => i !== index),
                                            )
                                        }
                                    >
                                        Remover
                                    </Button>
                                </div>
                            );
                        })}

                        <Button type="button" variant="secondary" onClick={() => setData('products', [...data.products, emptyLine])}>
                            Adicionar produto
                        </Button>
                    </section>

                    <dl className="bg-mocha-soft grid gap-2 rounded-md border border-[#ece7e1] p-4 text-sm sm:grid-cols-2" aria-live="polite">
                        <dt className="text-neutral-600">Custo do serviço</dt>
                        <dd className="font-medium" data-testid="service-cost">
                            {formatMoney(cost)}
                        </dd>
                        <dt className="text-neutral-600">Margem estimada</dt>
                        <dd
                            className={`font-medium ${estimatedMargin !== null && estimatedMargin < 0 ? 'text-red-600' : ''}`}
                            data-testid="estimated-margin"
                        >
                            {estimatedMargin === null ? '—' : formatMoney(estimatedMargin)}
                        </dd>
                    </dl>

                    <FormActions processing={processing} cancelHref="/services" />
                </form>
            </FormCard>
        </AppLayout>
    );
}
