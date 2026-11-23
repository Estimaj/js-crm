import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface AppointmentRow {
    id: number;
    date: string;
    date_iso: string;
    time: string;
    client_id: number;
    client_name: string;
    service_name: string;
    status: string;
    status_label: string;
}

interface LowStockProduct {
    id: number;
    name: string;
    stock: string;
    minimum_quantity: string;
}

interface Props {
    today: AppointmentRow[];
    pending: AppointmentRow[];
    revenue: { today: string; month: string };
    low_stock: LowStockProduct[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Painel',
        href: '/dashboard',
    },
];

function Card({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="border-sidebar-border/70 dark:border-sidebar-border space-y-3 rounded-xl border p-4">
            <h2 className="text-sm font-medium">{title}</h2>
            {children}
        </section>
    );
}

function Figure({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-muted-foreground text-xs">{label}</p>
            <p className="text-2xl font-semibold">{value}</p>
        </div>
    );
}

function AppointmentList({ rows, empty, showDate }: { rows: AppointmentRow[]; empty: string; showDate: boolean }) {
    if (rows.length === 0) {
        return <p className="text-muted-foreground text-sm">{empty}</p>;
    }

    return (
        <ul className="divide-y text-sm">
            {rows.map((row) => (
                <li key={row.id} className="flex items-center justify-between gap-2 py-2">
                    <div>
                        <Link href={`/agenda?view=day&date=${row.date_iso}`} className="font-medium hover:underline">
                            {showDate ? `${row.date} ${row.time}` : row.time}
                        </Link>{' '}
                        <Link href={`/clientes/${row.client_id}`} className="hover:underline">
                            {row.client_name}
                        </Link>
                        <span className="text-muted-foreground"> · {row.service_name}</span>
                    </div>
                    <span className="text-muted-foreground text-xs">{row.status_label}</span>
                </li>
            ))}
        </ul>
    );
}

export default function Dashboard({ today, pending, revenue, low_stock }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Painel" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-wrap gap-2">
                    <Button asChild>
                        <Link href="/agenda">Nova marcação</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/clientes/create">Novo cliente</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/compras/create">Nova compra</Link>
                    </Button>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Card title="As minhas marcações de hoje">
                        <AppointmentList rows={today} empty="Sem marcações para hoje." showDate={false} />
                    </Card>
                    <Card title="As minhas marcações pendentes">
                        <AppointmentList rows={pending} empty="Nenhuma marcação por confirmar." showDate />
                    </Card>
                    <Card title="Faturação do salão">
                        <div className="flex gap-8">
                            <Figure label="Hoje" value={revenue.today} />
                            <Figure label="Este mês" value={revenue.month} />
                        </div>
                    </Card>
                    <Card title="Produtos abaixo do mínimo">
                        {low_stock.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nenhum produto abaixo do mínimo.</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {low_stock.map((product) => (
                                    <li key={product.id} className="flex items-center justify-between gap-2 py-2">
                                        <Link href={`/produtos/${product.id}`} className="font-medium hover:underline">
                                            {product.name}
                                        </Link>
                                        <span className="text-muted-foreground text-xs">
                                            {product.stock} (mín. {product.minimum_quantity})
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
