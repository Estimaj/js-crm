import { DateRangePicker } from '@/components/date-range-picker';
import ExpenseDialog from '@/components/expense-dialog';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type DateRange } from '@/lib/date-range';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { HandCoins, PiggyBank, Plus, Receipt, TrendingUp, Wallet } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Financeiro', href: '/financeiro' }];

type Cards = {
    revenue: string;
    expenses: string;
    profit: string;
    expected_balance: string;
    payments_received: string;
};

type ExpenseRow = { id: number; description: string; kind: string; amount: string; date: string; status: 'paid' | 'pending' };
type PurchaseRow = { id: number; supplier: string; total: string; date: string };

export default function Financeiro({
    range,
    today,
    cards,
    services_revenue,
    expenses,
    purchases,
}: {
    range: DateRange;
    today: string;
    cards: Cards;
    services_revenue: string;
    expenses: ExpenseRow[];
    purchases: PurchaseRow[];
}) {
    const [recording, setRecording] = useState(false);

    const pick = (next: DateRange) => {
        router.get('/financeiro', { start: next.from, end: next.to }, { preserveScroll: true, preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Financeiro" />

            <PageHeader label="Negócio" title="Financeiro" subtitle="Os números do período: o que entrou, o que saiu e o que fica.">
                <DateRangePicker value={range} onChange={pick} />
                <Button onClick={() => setRecording(true)}>
                    <Plus /> Registar despesa
                </Button>
            </PageHeader>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <NumberCard icon={Wallet} label="Faturação" value={cards.revenue} />
                <NumberCard icon={Receipt} label="Despesas" value={cards.expenses} />
                <NumberCard icon={PiggyBank} label="Lucro" value={cards.profit} />
                <NumberCard icon={TrendingUp} label="Saldo estimado" value={cards.expected_balance} />
                <NumberCard icon={HandCoins} label="Pagamentos recebidos" value={cards.payments_received} />
            </div>

            <div className="mt-6">
                <TableCard>
                    <table>
                        <thead>
                            <tr>
                                <th>Descrição</th>
                                <th>Tipo</th>
                                <th className="text-right">Valor</th>
                                <th>Data</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <strong>Serviços</strong>
                                </td>
                                <td>Receita</td>
                                <td className="text-right">{services_revenue}</td>
                                <td />
                                <td />
                            </tr>
                            {expenses.map((expense) => (
                                <tr key={`expense-${expense.id}`}>
                                    <td>
                                        <strong>{expense.description}</strong>
                                    </td>
                                    <td>{expense.kind}</td>
                                    <td className="text-right">{expense.amount}</td>
                                    <td>{expense.date}</td>
                                    <td>
                                        <StatusPill status={expense.status} />
                                    </td>
                                </tr>
                            ))}
                            {purchases.map((purchase) => (
                                <tr key={`purchase-${purchase.id}`}>
                                    <td>
                                        <strong>{purchase.supplier}</strong>
                                    </td>
                                    <td>
                                        <Link href={`/compras/${purchase.id}`} className="underline">
                                            Compra
                                        </Link>
                                    </td>
                                    <td className="text-right">{purchase.total}</td>
                                    <td>{purchase.date}</td>
                                    <td />
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </TableCard>
            </div>

            {recording && <ExpenseDialog today={today} onClose={() => setRecording(false)} />}
        </AppLayout>
    );
}
