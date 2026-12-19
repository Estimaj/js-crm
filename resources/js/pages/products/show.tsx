import { FormActions, FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ProductSummary {
    id: number;
    name: string;
    stock: string;
    minimum_quantity: string;
    low_stock: boolean;
    unit_label: string;
}

interface MovementRow {
    id: number;
    date: string;
    type: 'inbound' | 'outbound' | 'adjustment' | 'reversal';
    quantity: string;
    cost: string | null;
    reason: string | null;
    recorded_by: string;
    reverses_movement_id: number | null;
    reversed: boolean;
}

const typeLabels: Record<MovementRow['type'], string> = {
    inbound: 'Entrada',
    outbound: 'Saída',
    adjustment: 'Ajuste',
    reversal: 'Reversão',
};

interface CostHistoryRow {
    id: number;
    purchase_id: number;
    date: string;
    supplier: string;
    unit_cost: string;
}

export default function ProductsShow({
    product,
    movements,
    cost_history,
}: {
    product: ProductSummary;
    movements: MovementRow[];
    cost_history: CostHistoryRow[];
}) {
    const { data, setData, post, errors, processing, reset } = useForm({
        direction: 'increase',
        quantity: '',
        reason: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Stock e Material', href: '/products' },
        { title: product.name, href: `/products/${product.id}` },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(`/products/${product.id}/movements`, { preserveScroll: true, onSuccess: () => reset() });
    };

    const { ask, errorFor, dialog } = useConfirmation();

    const reverse = (movement: MovementRow) =>
        ask({
            key: movement.id,
            label: 'Reverter movimento',
            title: 'Reverter este movimento?',
            description: 'Fica registado um movimento de reversão e o original não é alterado.',
            confirmLabel: 'Reverter',
            tone: 'neutral',
            run: (callbacks) => router.post(`/products/${product.id}/movements/${movement.id}/reverse`, {}, { ...callbacks, preserveScroll: true }),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={product.name} />

            <PageHeader
                label="Inventário e consumíveis"
                title={product.name}
                subtitle={`Stock atual: ${product.stock} (mínimo ${product.minimum_quantity})`}
            >
                <StatusPill status={product.low_stock ? 'below_minimum' : 'in_stock'} />
                <Button asChild variant="outline">
                    <Link href={`/products/${product.id}/edit`}>Editar</Link>
                </Button>
            </PageHeader>

            <div className="space-y-6">
                <FormCard className="max-w-xl">
                    <form onSubmit={submit} className="space-y-5">
                        <h2 className="text-sm font-semibold text-[#473a31]">Ajuste manual</h2>

                        <FormField label="Tipo de ajuste" htmlFor="direction">
                            <select
                                id="direction"
                                value={data.direction}
                                onChange={(e) => setData('direction', e.target.value)}
                                className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs"
                            >
                                <option value="increase">Aumentar stock</option>
                                <option value="decrease">Diminuir stock</option>
                            </select>
                            <InputError message={errors.direction} />
                        </FormField>

                        <FormField label={`Quantidade (${product.unit_label})`} htmlFor="quantity">
                            <Input
                                id="quantity"
                                inputMode="decimal"
                                value={data.quantity}
                                onChange={(e) => setData('quantity', e.target.value)}
                                required
                                placeholder="0"
                            />
                            <InputError message={errors.quantity} />
                        </FormField>

                        <FormField label="Motivo" htmlFor="reason">
                            <Input id="reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} required />
                            <InputError message={errors.reason} />
                        </FormField>

                        <FormActions submitLabel="Registar ajuste" processing={processing} />
                    </form>
                </FormCard>

                <section>
                    <h2 className="mb-2 text-sm font-semibold text-[#473a31]">Histórico de custos</h2>

                    <TableCard>
                        {cost_history.length === 0 ? (
                            <p className="text-muted-foreground px-4 py-6 text-sm">Ainda não há compras confirmadas.</p>
                        ) : (
                            <table>
                                <thead>
                                    <tr>
                                        <th>Data</th>
                                        <th>Fornecedor</th>
                                        <th>Custo por unidade</th>
                                        <th>
                                            <span className="sr-only">Ações</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {cost_history.map((entry) => (
                                        <tr key={entry.id}>
                                            <td>{entry.date}</td>
                                            <td>{entry.supplier}</td>
                                            <td>{entry.unit_cost}</td>
                                            <td className="text-right">
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/purchases/${entry.purchase_id}`}>Ver compra</Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </TableCard>
                </section>

                <section>
                    <h2 className="mb-2 text-sm font-semibold text-[#473a31]">Movimentos de stock</h2>
                    <TableCard>
                        {movements.length === 0 ? (
                            <p className="text-muted-foreground px-4 py-6 text-sm">Ainda não há movimentos.</p>
                        ) : (
                            <table>
                                <thead>
                                    <tr>
                                        <th>Data</th>
                                        <th>Tipo</th>
                                        <th>Quantidade</th>
                                        <th>Custo</th>
                                        <th>Registado por</th>
                                        <th>
                                            <span className="sr-only">Ações</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.map((movement) => (
                                        <tr key={movement.id}>
                                            <td>{movement.date}</td>
                                            <td>
                                                {typeLabels[movement.type]}
                                                {movement.reason && <span className="text-muted-foreground block text-xs">{movement.reason}</span>}
                                                {Boolean(movement.reverses_movement_id) && (
                                                    <span className="text-muted-foreground block text-xs">
                                                        Reverte o movimento #{movement.reverses_movement_id}
                                                    </span>
                                                )}
                                            </td>
                                            <td>{movement.quantity}</td>
                                            <td>{movement.cost ?? '—'}</td>
                                            <td>{movement.recorded_by}</td>
                                            <td className="text-right">
                                                {movement.reversed ? (
                                                    <StatusPill status="neutral">Revertido</StatusPill>
                                                ) : (
                                                    <RowMenu label="Ações do movimento">
                                                        <DropdownMenuItem onSelect={() => reverse(movement)}>Reverter</DropdownMenuItem>
                                                    </RowMenu>
                                                )}
                                                {/* In the last cell, so a phone's scrolled table still shows the reason. */}
                                                <InputError message={errorFor(movement.id)} className="mt-1 ml-auto max-w-48" />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </TableCard>
                </section>
            </div>

            {dialog}
        </AppLayout>
    );
}
