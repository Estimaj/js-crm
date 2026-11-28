import DialogShell from '@/components/appointments/dialog-shell';
import { FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs';

export type EditableExpense = {
    id: number;
    description: string;
    amount_input: string;
    date_value: string;
    vat_rate: number;
    kind_value: string;
    status: string;
};

/** The form card in a dialog that records an Expense, or edits `expense` when given. The amount is typed in euros. */
export default function ExpenseDialog({ today, expense, onClose }: { today: string; expense?: EditableExpense; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        description: expense?.description ?? '',
        amount: expense?.amount_input ?? '',
        date: expense?.date_value ?? today,
        vat_rate: String(expense?.vat_rate ?? 23),
        kind: expense?.kind_value ?? 'other',
        status: expense?.status ?? 'paid',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (expense) {
            put(`/financeiro/despesas/${expense.id}`, options);
        } else {
            post('/financeiro/despesas', options);
        }
    };

    return (
        <DialogShell
            label={expense ? 'Editar despesa' : 'Nova despesa'}
            title={expense ? 'Editar despesa' : 'Registar despesa'}
            description="Uma despesa do salão que não é uma compra."
            onClose={onClose}
            end={
                <>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button type="submit" form="expense-form" disabled={processing}>
                        Guardar
                    </Button>
                </>
            }
        >
            <form id="expense-form" onSubmit={submit}>
                <FormCard className="grid gap-4 border-0 p-0 shadow-none md:p-0">
                    <FormField label="Descrição" htmlFor="expense_description">
                        <Input id="expense_description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        <InputError message={errors.description} />
                    </FormField>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Valor (€)" htmlFor="expense_amount">
                            <Input
                                id="expense_amount"
                                inputMode="decimal"
                                placeholder="0,00"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                            />
                            <InputError message={errors.amount} />
                        </FormField>
                        <FormField label="Data" htmlFor="expense_date">
                            <Input id="expense_date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} />
                            <InputError message={errors.date} />
                        </FormField>
                        <FormField label="IVA" htmlFor="expense_vat_rate">
                            <select
                                id="expense_vat_rate"
                                className={selectClass}
                                value={data.vat_rate}
                                onChange={(e) => setData('vat_rate', e.target.value)}
                            >
                                <option value="23">23%</option>
                                <option value="0">0%</option>
                            </select>
                            <InputError message={errors.vat_rate} />
                        </FormField>
                        <FormField label="Tipo" htmlFor="expense_kind">
                            <select id="expense_kind" className={selectClass} value={data.kind} onChange={(e) => setData('kind', e.target.value)}>
                                <option value="fixed">Fixa</option>
                                <option value="variable">Variável</option>
                                <option value="other">Outra</option>
                            </select>
                            <InputError message={errors.kind} />
                        </FormField>
                    </div>

                    <FormField label="Estado" htmlFor="expense_status">
                        <select id="expense_status" className={selectClass} value={data.status} onChange={(e) => setData('status', e.target.value)}>
                            <option value="paid">Paga</option>
                            <option value="pending">Pendente</option>
                        </select>
                        <InputError message={errors.status} />
                    </FormField>
                </FormCard>
            </form>
        </DialogShell>
    );
}
