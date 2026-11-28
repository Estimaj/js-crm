import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

interface PurchaseDetail {
    id: number;
    date: string;
    supplier: { id: number; name: string };
    status: 'under_review' | 'confirmed';
    vat_rate: number;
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

export default function PurchasesShow({ purchase }: { purchase: PurchaseDetail }) {
    const { errors } = usePage().props;
    const underReview = purchase.status === 'under_review';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Compras', href: '/purchases' },
        { title: `Compra #${purchase.id}`, href: `/purchases/${purchase.id}` },
    ];

    const confirm = () => {
        if (window.confirm('Confirmar esta compra? Os produtos entram em stock e as linhas deixam de poder ser alteradas.')) {
            router.post(`/purchases/${purchase.id}/confirm`, {}, { preserveScroll: true });
        }
    };

    const remove = () => {
        const message = underReview ? 'Apagar esta compra?' : 'Apagar esta compra? O stock que ela adicionou é revertido.';

        if (window.confirm(message)) {
            router.delete(`/purchases/${purchase.id}`);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Compra #${purchase.id}`} />

            <PageHeader label="Inventário e consumíveis" title={`Compra #${purchase.id}`}>
                <StatusPill status={underReview ? 'under_review' : 'confirmed'} />
                {underReview && (
                    <>
                        <Button asChild variant="outline">
                            <Link href={`/purchases/${purchase.id}/edit`}>Editar</Link>
                        </Button>
                        <Button onClick={confirm}>Confirmar compra</Button>
                    </>
                )}
                <Button variant="ghost" onClick={remove}>
                    Apagar
                </Button>
            </PageHeader>

            <p className="text-muted-foreground -mt-3 mb-4 text-sm">
                <Link href={`/suppliers/${purchase.supplier.id}`} className="underline">
                    {purchase.supplier.name}
                </Link>{' '}
                · {purchase.date} · IVA {purchase.vat_rate}%{purchase.confirmed_at && ` · confirmada em ${purchase.confirmed_at}`}
            </p>

            <InputError message={errors.confirm} />

            <TableCard>
                <table>
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Quantidade recebida</th>
                            <th>Total pago</th>
                            <th>Custo por unidade</th>
                        </tr>
                    </thead>
                    <tbody>
                        {purchase.lines.map((line) => (
                            <tr key={line.id}>
                                <td>
                                    <Link href={`/products/${line.product.id}`}>
                                        <strong>{line.product.name}</strong>
                                    </Link>
                                </td>
                                <td>{line.received}</td>
                                <td>{line.total_paid}</td>
                                <td>{line.unit_cost ?? '—'}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colSpan={2}>
                                <strong>Total</strong>
                            </td>
                            <td colSpan={2}>
                                <strong>{purchase.total}</strong>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </TableCard>
        </AppLayout>
    );
}
