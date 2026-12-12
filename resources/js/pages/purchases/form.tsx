import { FormActions, FormCard } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import SearchableSelect from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SelectOption } from '@/lib/option-search';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type LineValues = {
    product_id: number | '';
    packages: string;
    total_paid: string;
};

interface PurchaseValues {
    id: number;
    supplier_id: number;
    purchase_date: string;
    vat_rate: number;
    lines: LineValues[];
}

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs';
const labelClass = 'text-muted-foreground text-xs font-bold tracking-[0.08em] uppercase';

export default function PurchasesForm({
    purchase,
    supplier_id,
    suppliers,
    products,
}: {
    purchase: PurchaseValues | null;
    supplier_id: number | null;
    suppliers: { id: number; name: string }[];
    products: { id: number; name: string; package: string }[];
}) {
    const emptyLine: LineValues = { product_id: '', packages: '', total_paid: '' };
    const [today] = useState(() => new Date().toISOString().slice(0, 10));
    const { data, setData, post, put, errors, processing } = useForm<{
        supplier_id: number | '';
        purchase_date: string;
        vat_rate: number;
        lines: LineValues[];
    }>({
        supplier_id: purchase?.supplier_id ?? supplier_id ?? '',
        purchase_date: purchase?.purchase_date ?? today,
        vat_rate: purchase?.vat_rate ?? 23,
        lines: purchase?.lines ?? [emptyLine],
    });
    const supplierOptions: SelectOption[] = suppliers.map((supplier) => ({ value: String(supplier.id), label: supplier.name }));
    // The package text is part of the label, so the search matches it.
    const productOptions: SelectOption[] = products.map((product) => ({
        value: String(product.id),
        label: `${product.name} (embalagem de ${product.package})`,
    }));
    const lineErrors = errors as Record<string, string | undefined>;

    const title = purchase ? `Editar compra #${purchase.id}` : 'Nova compra';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Compras', href: '/purchases' },
        { title, href: purchase ? `/purchases/${purchase.id}/edit` : '/purchases/create' },
    ];

    const setLine = (index: number, values: Partial<LineValues>) =>
        setData(
            'lines',
            data.lines.map((line, i) => (i === index ? { ...line, ...values } : line)),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (purchase) {
            put(`/purchases/${purchase.id}`);
        } else {
            post('/purchases');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <PageHeader
                label="Inventário e consumíveis"
                title={title}
                subtitle="A compra fica em revisão até ser confirmada; só então os produtos entram em stock."
            />

            <FormCard className="max-w-3xl">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {/* The single track is minmax(0, 1fr), not auto: an auto track grows to the full name, so a long Fornecedor
                            would run past its cell instead of truncating. */}
                        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-2">
                            <Label className={labelClass} htmlFor="supplier_id">
                                Fornecedor
                            </Label>
                            <SearchableSelect
                                id="supplier_id"
                                options={supplierOptions}
                                value={data.supplier_id === '' ? '' : String(data.supplier_id)}
                                onChange={(value) => setData('supplier_id', Number(value))}
                                required
                                placeholder="Pesquisar fornecedor…"
                                emptyText="Nenhum fornecedor encontrado."
                                label="Fornecedor"
                            />
                            <InputError message={errors.supplier_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label className={labelClass} htmlFor="purchase_date">
                                Data
                            </Label>
                            <Input
                                id="purchase_date"
                                type="date"
                                value={data.purchase_date}
                                onChange={(e) => setData('purchase_date', e.target.value)}
                                required
                            />
                            <InputError message={errors.purchase_date} />
                        </div>

                        <div className="grid gap-2">
                            <Label className={labelClass} htmlFor="vat_rate">
                                IVA
                            </Label>
                            <select
                                id="vat_rate"
                                value={data.vat_rate}
                                onChange={(e) => setData('vat_rate', Number(e.target.value))}
                                className={selectClass}
                            >
                                <option value={23}>23%</option>
                                <option value={0}>0%</option>
                            </select>
                            <InputError message={errors.vat_rate} />
                        </div>
                    </div>

                    <section className="space-y-3">
                        <h2 className="font-medium">Linhas</h2>
                        <InputError message={errors.lines} />

                        {data.lines.map((line, index) => (
                            <div
                                key={index}
                                className="grid grid-cols-1 items-end gap-3 rounded-md border p-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                            >
                                {/* The single track is minmax(0, 1fr), not auto: an auto track grows to the full label, so a long Produto
                                    would run past its cell instead of truncating. */}
                                <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-2">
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
                                    <InputError message={lineErrors[`lines.${index}.product_id`]} />
                                </div>

                                <div className="grid gap-2">
                                    <Label className={labelClass} htmlFor={`packages-${index}`}>
                                        Embalagens recebidas
                                    </Label>
                                    <Input
                                        id={`packages-${index}`}
                                        inputMode="numeric"
                                        value={line.packages}
                                        onChange={(e) => setLine(index, { packages: e.target.value })}
                                        required
                                    />
                                    <InputError message={lineErrors[`lines.${index}.packages`]} />
                                </div>

                                <div className="grid gap-2">
                                    <Label className={labelClass} htmlFor={`total-${index}`}>
                                        Total pago (€)
                                    </Label>
                                    <Input
                                        id={`total-${index}`}
                                        inputMode="decimal"
                                        value={line.total_paid}
                                        onChange={(e) => setLine(index, { total_paid: e.target.value })}
                                        required
                                    />
                                    <InputError message={lineErrors[`lines.${index}.total_paid`]} />
                                </div>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    disabled={data.lines.length === 1}
                                    onClick={() =>
                                        setData(
                                            'lines',
                                            data.lines.filter((_, i) => i !== index),
                                        )
                                    }
                                >
                                    Remover
                                </Button>
                            </div>
                        ))}

                        <Button type="button" variant="secondary" onClick={() => setData('lines', [...data.lines, emptyLine])}>
                            Adicionar linha
                        </Button>
                    </section>

                    <FormActions processing={processing} cancelHref={purchase ? `/purchases/${purchase.id}` : '/purchases'} />
                </form>
            </FormCard>
        </AppLayout>
    );
}
