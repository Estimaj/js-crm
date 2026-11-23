import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

interface PurchaseDetail {
    id: number;
    date: string;
    supplier: { id: number; name: string };
    status: 'under_review' | 'confirmed';
    confirmed_at: string | null;
    total: string;
    lines: {
        id: number;
        product: { id: number; name: string };
        received: string;
        total_paid: string;
        unit_cost: string | null;
    }[];
}

export default function ComprasShow({ purchase }: { purchase: PurchaseDetail }) {
    const { errors } = usePage().props;
    const underReview = purchase.status === 'under_review';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Compras', href: '/compras' },
        { title: `Compra #${purchase.id}`, href: `/compras/${purchase.id}` },
    ];

    const confirm = () => {
        if (window.confirm('Confirmar esta compra? Os produtos entram em stock e as linhas deixam de poder ser alteradas.')) {
            router.post(`/compras/${purchase.id}/confirmar`, {}, { preserveScroll: true });
        }
    };

    const remove = () => {
        const message = underReview ? 'Apagar esta compra?' : 'Apagar esta compra? O stock que ela adicionou é revertido.';

        if (window.confirm(message)) {
            router.delete(`/compras/${purchase.id}`);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Compra #${purchase.id}`} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">
                            Compra #{purchase.id}{' '}
                            {underReview ? <Badge variant="destructive">Em revisão</Badge> : <Badge variant="secondary">Confirmada</Badge>}
                        </h1>
                        <p className="text-sm text-neutral-600">
                            <Link href={`/fornecedores/${purchase.supplier.id}`} className="underline">
                                {purchase.supplier.name}
                            </Link>{' '}
                            · {purchase.date}
                            {purchase.confirmed_at && ` · confirmada em ${purchase.confirmed_at}`}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {underReview && (
                            <>
                                <Button asChild variant="secondary">
                                    <Link href={`/compras/${purchase.id}/edit`}>Editar</Link>
                                </Button>
                                <Button onClick={confirm}>Confirmar compra</Button>
                            </>
                        )}
                        <Button variant="ghost" onClick={remove}>
                            Apagar
                        </Button>
                    </div>
                </div>

                <InputError message={errors.confirm} />

                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-neutral-50 text-neutral-600">
                            <tr>
                                <th className="px-4 py-2 font-medium">Produto</th>
                                <th className="px-4 py-2 font-medium">Quantidade recebida</th>
                                <th className="px-4 py-2 font-medium">Total pago</th>
                                <th className="px-4 py-2 font-medium">Custo por unidade</th>
                            </tr>
                        </thead>
                        <tbody>
                            {purchase.lines.map((line) => (
                                <tr key={line.id} className="border-b last:border-0">
                                    <td className="px-4 py-2 font-medium">
                                        <Link href={`/produtos/${line.product.id}`} className="underline">
                                            {line.product.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-2">{line.received}</td>
                                    <td className="px-4 py-2">{line.total_paid}</td>
                                    <td className="px-4 py-2">{line.unit_cost ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t font-medium">
                                <td className="px-4 py-2" colSpan={2}>
                                    Total
                                </td>
                                <td className="px-4 py-2" colSpan={2}>
                                    {purchase.total}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
