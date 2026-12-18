import { DateRangePicker } from '@/components/date-range-picker';
import ExpenseDialog, { type EditableExpense } from '@/components/expense-dialog';
import InputError from '@/components/input-error';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type DateRange } from '@/lib/date-range';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { HandCoins, PiggyBank, Plus, Receipt, TrendingUp, Wallet } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Financeiro', href: '/finance' }];

type Cards = {
    revenue: string;
    expenses: string;
    profit: string;
    expected_balance: string;
    payments_received: string;
};

type ExpenseRow = EditableExpense & { kind: string; amount: string; date: string; status: 'paid' | 'pending' };
type PurchaseRow = { id: number; supplier: string; total: string; date: string };

export default function Finance({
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
    const [editing, setEditing] = useState<ExpenseRow | null>(null);

    const markPaid = (expense: ExpenseRow) => router.post(`/finance/expenses/${expense.id}/pay`, {}, { preserveScroll: true });

    const { ask, errorFor, dialog } = useConfirmation();

    const remove = (expense: ExpenseRow) =>
        ask({
            key: expense.id,
            label: 'Apagar despesa',
            title: `Apagar a despesa "${expense.description}"?`,
            description: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Apagar',
            run: (callbacks) => router.delete(`/finance/expenses/${expense.id}`, { ...callbacks, preserveScroll: true }),
        });

    const pick = (next: DateRange) => {
        router.get('/finance', { start: next.from, end: next.to }, { preserveScroll: true, preserveState: true });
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
                <TableCard scrollable>
                    <table>
                        <thead>
                            <tr>
                                <th>Descrição</th>
                                <th>Tipo</th>
                                <th className="text-right">Valor</th>
                                <th>Data</th>
                                <th>Estado</th>
                                <th />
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
                                <td />
                            </tr>
                            {expenses.map((expense) => (
                                <tr key={`expense-${expense.id}`}>
                                    <td>
                                        <strong>{expense.description}</strong>
                                        <InputError message={errorFor(expense.id)} className="mt-1" />
                                    </td>
                                    <td>{expense.kind}</td>
                                    <td className="text-right">{expense.amount}</td>
                                    <td>{expense.date}</td>
                                    <td>
                                        <StatusPill status={expense.status} />
                                    </td>
                                    <td className="text-right">
                                        <RowMenu label={`Ações da despesa ${expense.description}`}>
                                            <DropdownMenuItem onSelect={() => setEditing(expense)}>Editar</DropdownMenuItem>
                                            {expense.status === 'pending' && (
                                                <DropdownMenuItem onSelect={() => markPaid(expense)}>Marcar como paga</DropdownMenuItem>
                                            )}
                                            <DropdownMenuItem onSelect={() => remove(expense)}>Apagar</DropdownMenuItem>
                                        </RowMenu>
                                    </td>
                                </tr>
                            ))}
                            {purchases.map((purchase) => (
                                <tr key={`purchase-${purchase.id}`}>
                                    <td>
                                        <strong>{purchase.supplier}</strong>
                                    </td>
                                    <td>
                                        <Link href={`/purchases/${purchase.id}`} className="underline">
                                            Compra
                                        </Link>
                                    </td>
                                    <td className="text-right">{purchase.total}</td>
                                    <td>{purchase.date}</td>
                                    <td />
                                    <td />
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </TableCard>
            </div>

            {recording && <ExpenseDialog today={today} onClose={() => setRecording(false)} />}
            {editing && <ExpenseDialog key={editing.id} today={today} expense={editing} onClose={() => setEditing(null)} />}
            {dialog}
        </AppLayout>
    );
}
