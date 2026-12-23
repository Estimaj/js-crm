import DeleteLinkedExpenseDialog from '@/components/delete-linked-expense-dialog';
import InputError from '@/components/input-error';
import LinkedExpenseOfferDialog, { type LinkedExpenseOffer, offerFrom } from '@/components/linked-expense-offer-dialog';
import { NumberCard } from '@/components/number-card';
import ObligationDialog, { type EditableObligation } from '@/components/obligation-dialog';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { CalendarClock, ListChecks, Plus, Wallet } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Obrigações', href: '/obligations' }];

type Cards = { todo_count: number; next_due: string; todo_amount: string };

type ObligationRow = EditableObligation & {
    type: string;
    due_date: string;
    amount: string;
    status_label: string;
    tone: 'danger' | 'warning' | 'neutral';
};

/** The Despesa associada's status, with a tooltip on the link rule. It opens on keyboard focus as well as on hover. */
function LinkedExpenseStatus({ status }: { status: ObligationRow['expense_status'] }) {
    if (status === null) {
        return <span className="text-muted-foreground">Sem despesa associada</span>;
    }

    return (
        <TooltipProvider delayDuration={150}>
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        className="focus-visible:ring-ring cursor-help rounded-full focus-visible:ring-2 focus-visible:ring-offset-1 focus-visible:outline-none"
                    >
                        <StatusPill status={status === 'paid' ? 'paid' : 'pending'}>{status === 'paid' ? 'Paga' : 'Pendente'}</StatusPill>
                    </button>
                </TooltipTrigger>
                <TooltipContent className="max-w-xs">
                    A despesa associada segue a obrigação. Alterações à descrição, ao valor, à data ou ao estado em Despesas são substituídas da
                    próxima vez que a obrigação for guardada.
                </TooltipContent>
            </Tooltip>
        </TooltipProvider>
    );
}

export default function Obligations({ cards, obligations, today }: { cards: Cards; obligations: ObligationRow[]; today: string }) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<ObligationRow | null>(null);

    const [offering, setOffering] = useState<ObligationRow | null>(null);
    const [offer, setOffer] = useState<LinkedExpenseOffer>(() => offerFrom({ description: '', amount: '' }));
    const [offerErrors, setOfferErrors] = useState<Record<string, string | undefined>>({});
    const [saving, setSaving] = useState(false);

    // An Obligation with an amount and no linked Expense offers a paid Expense first; skipping is the default.
    const markDone = (obligation: ObligationRow, accepted = false) => {
        if (!accepted && offering === null && obligation.amount_input !== '' && !obligation.has_expense) {
            setOffer(offerFrom({ description: obligation.description, amount: obligation.amount_input }));
            setOfferErrors({});
            setOffering(obligation);
            return;
        }

        router.post(`/obligations/${obligation.id}/done`, accepted ? { expense: offer } : {}, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => setOffering(null),
            onError: (errors) => setOfferErrors(errors),
        });
    };

    // An Obligation with a Linked expense asks whether to delete the Expense too; keep is the default.
    const [deleting, setDeleting] = useState<ObligationRow | null>(null);

    const { ask, errorFor, dialog } = useConfirmation();

    const remove = (obligation: ObligationRow, deleteExpense = false) => {
        if (!obligation.has_expense) {
            ask({
                key: obligation.id,
                label: 'Apagar obrigação',
                title: `Apagar a obrigação "${obligation.description}"?`,
                description: 'Esta ação não pode ser desfeita.',
                confirmLabel: 'Apagar',
                run: (callbacks) => router.delete(`/obligations/${obligation.id}`, { ...callbacks, preserveScroll: true }),
            });
            return;
        }

        if (deleting === null) {
            setDeleting(obligation);
            return;
        }

        router.delete(`/obligations/${obligation.id}`, {
            data: deleteExpense ? { delete_expense: true } : {},
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => setDeleting(null),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Obrigações" />

            <PageHeader label="Negócio" title="Obrigações" subtitle="Lembretes do que há a tratar com as autoridades. Não contam em nenhum número.">
                <Button onClick={() => setAdding(true)}>
                    <Plus /> Adicionar obrigação
                </Button>
            </PageHeader>

            <div className="grid gap-4 sm:grid-cols-3">
                <NumberCard icon={ListChecks} label="Por tratar" value={String(cards.todo_count)} />
                <NumberCard icon={CalendarClock} label="Próximo prazo" value={cards.next_due} />
                <NumberCard icon={Wallet} label="Valor por tratar" value={cards.todo_amount} />
            </div>

            <div className="mt-6">
                <TableCard>
                    <table>
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Descrição</th>
                                <th>Prazo</th>
                                <th className="text-right">Valor</th>
                                <th>Estado</th>
                                <th>Despesa associada</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {obligations.map((obligation) => (
                                <tr key={obligation.id} className="cursor-pointer" onClick={() => setEditing(obligation)}>
                                    <td>{obligation.type}</td>
                                    <td>
                                        <strong>{obligation.description}</strong>
                                        <InputError message={errorFor(obligation.id)} className="mt-1" />
                                    </td>
                                    <td>{obligation.due_date}</td>
                                    <td className="text-right">{obligation.amount}</td>
                                    <td>
                                        <StatusPill status={obligation.tone}>{obligation.status_label}</StatusPill>
                                    </td>
                                    <td onClick={(e) => e.stopPropagation()}>
                                        <LinkedExpenseStatus status={obligation.expense_status} />
                                    </td>
                                    <td className="text-right" onClick={(e) => e.stopPropagation()}>
                                        <RowMenu label={`Ações da obrigação ${obligation.description}`}>
                                            {obligation.status === 'todo' && (
                                                <DropdownMenuItem onSelect={() => markDone(obligation)}>Marcar como tratada</DropdownMenuItem>
                                            )}
                                            <DropdownMenuItem onSelect={() => remove(obligation)}>Apagar</DropdownMenuItem>
                                        </RowMenu>
                                    </td>
                                </tr>
                            ))}
                            {obligations.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-muted-foreground text-center">
                                        Ainda não há obrigações.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </TableCard>
            </div>

            {offering && (
                <LinkedExpenseOfferDialog
                    title="Registar despesa paga?"
                    description="Regista já o pagamento desta obrigação em Despesas, como paga. Pode alterar os valores ou saltar."
                    defaultAnswer="skip"
                    offer={offer}
                    onOfferChange={setOffer}
                    errors={offerErrors}
                    processing={saving}
                    skipLabel="Saltar"
                    acceptLabel="Registar despesa paga"
                    acceptLabelShort="Registar"
                    onAccept={() => markDone(offering, true)}
                    onSkip={() => markDone(offering)}
                    onClose={() => markDone(offering)}
                />
            )}
            {deleting && (
                <DeleteLinkedExpenseDialog
                    title="Apagar a obrigação e a despesa associada?"
                    description={`A obrigação "${deleting.description}" tem uma despesa associada. Por defeito a despesa fica em Despesas, sem ligação a nada. Pode apagá-la também. A obrigação é apagada nos dois casos e esta ação não pode ser desfeita.`}
                    processing={saving}
                    keepLabel="Apagar e manter despesa"
                    deleteLabel="Apagar também a despesa"
                    onKeep={() => remove(deleting)}
                    onDelete={() => remove(deleting, true)}
                    onClose={() => setDeleting(null)}
                    start={
                        <Button type="button" variant="ghost" disabled={saving} onClick={() => setDeleting(null)}>
                            Cancelar
                        </Button>
                    }
                />
            )}
            {adding && <ObligationDialog today={today} onClose={() => setAdding(false)} />}
            {editing && <ObligationDialog key={editing.id} today={today} obligation={editing} onClose={() => setEditing(null)} />}
            {dialog}
        </AppLayout>
    );
}
