import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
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

export default function ProdutosShow({
    product,
    movements,
    cost_history,
}: {
    product: ProductSummary;
    movements: MovementRow[];
    cost_history: CostHistoryRow[];
}) {
    const { errors: pageErrors } = usePage().props;
    const { data, setData, post, errors, processing, reset } = useForm({
        direction: 'increase',
        quantity: '',
        reason: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Stock e Material', href: '/produtos' },
        { title: product.name, href: `/produtos/${product.id}` },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(`/produtos/${product.id}/movimentos`, { preserveScroll: true, onSuccess: () => reset() });
    };

    const reverse = (movement: MovementRow) => {
        if (window.confirm('Reverter este movimento? Fica registado um movimento de reversão e o original não é alterado.')) {
            router.post(`/produtos/${product.id}/movimentos/${movement.id}/reverter`, {}, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={product.name} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">{product.name}</h1>
                        <p className="text-sm text-neutral-600">
                            Stock atual: <span className="font-medium">{product.stock}</span> (mínimo {product.minimum_quantity}){' '}
                            {product.low_stock && <Badge variant="destructive">Stock baixo</Badge>}
                        </p>
                    </div>
                    <Button asChild variant="secondary">
                        <Link href={`/produtos/${product.id}/edit`}>Editar</Link>
                    </Button>
                </div>

                <form onSubmit={submit} className="max-w-xl space-y-4 rounded-md border p-4">
                    <h2 className="font-medium">Ajuste manual</h2>

                    <div className="grid gap-2">
                        <Label htmlFor="direction">Tipo de ajuste</Label>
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
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="quantity">Quantidade ({product.unit_label})</Label>
                        <Input
                            id="quantity"
                            inputMode="decimal"
                            value={data.quantity}
                            onChange={(e) => setData('quantity', e.target.value)}
                            required
                            placeholder="0"
                        />
                        <InputError message={errors.quantity} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="reason">Motivo</Label>
                        <Input id="reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} required />
                        <InputError message={errors.reason} />
                    </div>

                    <Button disabled={processing}>Registar ajuste</Button>
                </form>

                <section className="space-y-2">
                    <h2 className="font-medium">Histórico de custos</h2>

                    {cost_history.length === 0 ? (
                        <p className="text-sm text-neutral-600">Ainda não há compras confirmadas.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-neutral-50 text-neutral-600">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Data</th>
                                        <th className="px-4 py-2 font-medium">Fornecedor</th>
                                        <th className="px-4 py-2 font-medium">Custo por unidade</th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {cost_history.map((entry) => (
                                        <tr key={entry.id} className="border-b last:border-0">
                                            <td className="px-4 py-2">{entry.date}</td>
                                            <td className="px-4 py-2">{entry.supplier}</td>
                                            <td className="px-4 py-2">{entry.unit_cost}</td>
                                            <td className="px-4 py-2 text-right">
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/compras/${entry.purchase_id}`}>Ver compra</Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-2">
                    <h2 className="font-medium">Movimentos de stock</h2>
                    <InputError message={pageErrors.reversal} />

                    {movements.length === 0 ? (
                        <p className="text-sm text-neutral-600">Ainda não há movimentos.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-neutral-50 text-neutral-600">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Data</th>
                                        <th className="px-4 py-2 font-medium">Tipo</th>
                                        <th className="px-4 py-2 font-medium">Quantidade</th>
                                        <th className="px-4 py-2 font-medium">Custo</th>
                                        <th className="px-4 py-2 font-medium">Registado por</th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.map((movement) => (
                                        <tr key={movement.id} className="border-b last:border-0">
                                            <td className="px-4 py-2">{movement.date}</td>
                                            <td className="px-4 py-2">
                                                {typeLabels[movement.type]}
                                                {movement.reason && <span className="block text-neutral-600">{movement.reason}</span>}
                                                {movement.reverses_movement_id && (
                                                    <span className="block text-neutral-600">
                                                        Reverte o movimento #{movement.reverses_movement_id}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2">{movement.quantity}</td>
                                            <td className="px-4 py-2">{movement.cost ?? '—'}</td>
                                            <td className="px-4 py-2">{movement.recorded_by}</td>
                                            <td className="px-4 py-2 text-right">
                                                {movement.reversed ? (
                                                    <Badge variant="secondary">Revertido</Badge>
                                                ) : (
                                                    <Button variant="ghost" size="sm" onClick={() => reverse(movement)}>
                                                        Reverter
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
