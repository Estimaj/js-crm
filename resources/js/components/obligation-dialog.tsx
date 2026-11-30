import DialogShell from '@/components/appointments/dialog-shell';
import { FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import LinkedExpenseOfferDialog, { type LinkedExpenseOffer, offerFrom } from '@/components/linked-expense-offer-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs';

export type EditableObligation = {
    id: number;
    type_value: string;
    description: string;
    due_date_value: string;
    amount_input: string;
    status: string;
    has_expense: boolean;
};

/** The form card in a dialog that adds an Obligation, or edits `obligation` when given. The amount is typed in euros and may stay empty. */
export default function ObligationDialog({ today, obligation, onClose }: { today: string; obligation?: EditableObligation; onClose: () => void }) {
    const [offering, setOffering] = useState(false);
    const [offer, setOffer] = useState<LinkedExpenseOffer>(offerFrom({ description: '', amount: '' }));
    const { data, setData, transform, post, put, errors, processing } = useForm({
        type: obligation?.type_value ?? 'iva',
        description: obligation?.description ?? '',
        due_date: obligation?.due_date_value ?? today,
        amount: obligation?.amount_input ?? '',
        status: obligation?.status ?? 'todo',
    });

    // Marking an Obligation done from the form offers a paid Expense, which is skipped by default.
    const markingDone = obligation !== undefined && obligation.status !== 'done' && data.status === 'done';

    const save = (accepted: boolean) => {
        transform((form) => (accepted ? { ...form, expense: offer } : form));
        const options = {
            preserveScroll: true,
            onSuccess: onClose,
            onError: (formErrors: Record<string, string>) => setOffering(Object.keys(formErrors).some((key) => key.startsWith('expense.'))),
        };
        if (obligation) {
            put(`/obligations/${obligation.id}`, options);
        } else {
            post('/obligations', options);
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (data.amount.trim() !== '' && !obligation?.has_expense) {
            setOffer(offerFrom(data));
            setOffering(true);
        } else {
            save(false);
        }
    };

    const offerErrors = errors as Record<string, string | undefined>;

    if (offering) {
        return (
            <LinkedExpenseOfferDialog
                title={markingDone ? 'Registar despesa paga?' : 'Criar despesa associada?'}
                description={
                    markingDone
                        ? 'Regista já o pagamento desta obrigação em Despesas, como paga. Pode alterar os valores ou saltar.'
                        : 'Regista já o custo desta obrigação em Despesas. Pode alterar os valores.'
                }
                defaultAnswer={markingDone ? 'skip' : 'accept'}
                offer={offer}
                onOfferChange={setOffer}
                errors={offerErrors}
                processing={processing}
                skipLabel={markingDone ? 'Saltar' : 'Não'}
                acceptLabel={markingDone ? 'Registar despesa paga' : 'Sim, criar despesa associada'}
                acceptLabelShort={markingDone ? 'Registar' : 'Sim, criar'}
                onAccept={() => save(true)}
                onSkip={() => save(false)}
                onClose={() => (markingDone ? save(false) : setOffering(false))}
                start={
                    <Button type="button" variant="ghost" disabled={processing} onClick={() => setOffering(false)}>
                        Voltar
                    </Button>
                }
            />
        );
    }

    return (
        <DialogShell
            label={obligation ? 'Editar obrigação' : 'Nova obrigação'}
            title={obligation ? 'Editar obrigação' : 'Adicionar obrigação'}
            description="Um lembrete de algo a tratar com as autoridades. Não conta em nenhum número."
            onClose={onClose}
            end={
                <>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button type="submit" form="obligation-form" disabled={processing}>
                        Guardar
                    </Button>
                </>
            }
        >
            <form id="obligation-form" onSubmit={submit}>
                <FormCard className="grid gap-4 border-0 p-0 shadow-none md:p-0">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Tipo" htmlFor="obligation_type">
                            <select id="obligation_type" className={selectClass} value={data.type} onChange={(e) => setData('type', e.target.value)}>
                                <option value="iva">IVA</option>
                                <option value="social_security">Segurança Social</option>
                                <option value="irs">IRS</option>
                                <option value="other">Outra</option>
                            </select>
                            <InputError message={errors.type} />
                        </FormField>
                        <FormField label="Prazo" htmlFor="obligation_due_date">
                            <Input id="obligation_due_date" type="date" value={data.due_date} onChange={(e) => setData('due_date', e.target.value)} />
                            <InputError message={errors.due_date} />
                        </FormField>
                    </div>

                    <FormField label="Descrição" htmlFor="obligation_description">
                        <Input id="obligation_description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        <InputError message={errors.description} />
                    </FormField>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Valor (€)" htmlFor="obligation_amount">
                            <Input
                                id="obligation_amount"
                                inputMode="decimal"
                                placeholder="a confirmar"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                            />
                            <InputError message={errors.amount} />
                        </FormField>
                        <FormField label="Estado" htmlFor="obligation_status">
                            <select
                                id="obligation_status"
                                className={selectClass}
                                value={data.status}
                                onChange={(e) => setData('status', e.target.value)}
                            >
                                <option value="todo">Por tratar</option>
                                <option value="done">Tratada</option>
                            </select>
                            <InputError message={errors.status} />
                        </FormField>
                    </div>
                </FormCard>
            </form>
        </DialogShell>
    );
}
