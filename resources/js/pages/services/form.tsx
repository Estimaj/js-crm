import { FormActions, FormCard } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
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

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs';
const labelClass = 'text-muted-foreground text-xs font-bold tracking-[0.08em] uppercase';

// Typed euros or quantities (comma or dot, up to three decimals) as thousandths.
function parseThousandths(typed: string): number | null {
    const match = /^(\d{1,9})(?:[.,](\d{1,3}))?$/.exec(typed.trim());

    return match ? Number(match[1]) * 1000 + Number((match[2] ?? '').padEnd(3, '0')) : null;
}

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
        duration_minutes: string;
        price: string;
        uses_colour_formula: boolean;
        products: LineValues[];
    }>({
        // A category that is archived is not offered, so the form starts with none chosen.
        service_category_id: categories.some((category) => category.id === service?.service_category_id) ? (service?.service_category_id ?? '') : '',
        name: service?.name ?? '',
        duration_minutes: service?.duration_minutes ?? '',
        price: service?.price ?? '',
        uses_colour_formula: service?.uses_colour_formula ?? false,
        products: service?.products ?? [],
    });
    const categoryArchived = service?.service_category_id != null && !categories.some((category) => category.id === service.service_category_id);
    const lineErrors = errors as Record<string, string | undefined>;

    const title = service ? 'Editar serviço' : 'Novo serviço';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Serviços e Preços', href: '/services' },
        { title, href: service ? `/services/${service.id}/edit` : '/services/create' },
    ];

    // Same arithmetic as the server, in integers: thousandths, rounded half up.
    const productsCost = data.products.reduce((sum, line) => {
        const product = products.find((p) => p.id === line.product_id);
        const quantity = parseThousandths(line.quantity);

        return product && quantity !== null ? sum + Math.floor((quantity * product.cost_per_unit + 500) / 1000) : sum;
    }, 0);
    const minutes = /^\d+$/.test(data.duration_minutes) ? Number(data.duration_minutes) : 0;
    const labourCost = Math.floor((minutes * hourly_rate + 30) / 60);
    const cost = productsCost + labourCost;
    // The server accepts at most seven whole digits in a price.
    const price = /^\d{1,7}(?:[.,]\d{1,3})?$/.test(data.price.trim()) ? parseThousandths(data.price) : null;
    const margin = price === null ? null : price - cost;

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
                        <Label className={labelClass} htmlFor={categories.length === 0 ? undefined : 'service_category_id'}>
                            Categoria
                        </Label>
                        {categories.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                Não há categorias ativas.{' '}
                                <Link href="/service-categories" className="underline">
                                    Criar categoria em Categorias
                                </Link>
                            </p>
                        ) : (
                            <select
                                id="service_category_id"
                                value={data.service_category_id}
                                onChange={(e) => setData('service_category_id', Number(e.target.value))}
                                className={selectClass}
                                required
                            >
                                <option value="" disabled>
                                    Escolher categoria
                                </option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                        )}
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
                                        <select
                                            id={`product-${index}`}
                                            value={line.product_id}
                                            onChange={(e) => setLine(index, { product_id: Number(e.target.value) })}
                                            className={selectClass}
                                            required
                                        >
                                            <option value="" disabled>
                                                Escolher produto
                                            </option>
                                            {products.map((product) => (
                                                <option key={product.id} value={product.id}>
                                                    {product.name}
                                                </option>
                                            ))}
                                        </select>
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
                        <dd className={`font-medium ${margin !== null && margin < 0 ? 'text-red-600' : ''}`} data-testid="estimated-margin">
                            {margin === null ? '—' : formatMoney(margin)}
                        </dd>
                    </dl>

                    <FormActions processing={processing} cancelHref="/services" />
                </form>
            </FormCard>
        </AppLayout>
    );
}
