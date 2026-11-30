import DialogShell from '@/components/appointments/dialog-shell';
import { FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type ReactNode } from 'react';

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs';

export type LinkedExpenseOffer = { description: string; amount: string; vat_rate: string; kind: string };

/** The offer pre-filled from an Obligation: VAT 0% and kind Outra, as in the creation prompt. */
export const offerFrom = (obligation: { description: string; amount: string }): LinkedExpenseOffer => ({
    description: obligation.description,
    amount: obligation.amount,
    vat_rate: '0',
    kind: 'other',
});

/**
 * The editable Despesa associada offered for an Obligation, in a dialog. Two flavours:
 * the creation prompt (`defaultAnswer` "accept": Enter accepts) and the offer on done (`defaultAnswer` "skip":
 * Enter never accepts, the skip button has focus, and closing the dialog skips).
 */
export default function LinkedExpenseOfferDialog({
    title,
    description,
    defaultAnswer,
    offer,
    onOfferChange,
    errors,
    processing,
    skipLabel,
    acceptLabel,
    acceptLabelShort,
    onAccept,
    onSkip,
    onClose,
    start,
}: {
    title: string;
    description: string;
    defaultAnswer: 'accept' | 'skip';
    offer: LinkedExpenseOffer;
    onOfferChange: (offer: LinkedExpenseOffer) => void;
    errors: Record<string, string | undefined>;
    processing: boolean;
    skipLabel: string;
    acceptLabel: string;
    acceptLabelShort: string;
    onAccept: () => void;
    onSkip: () => void;
    onClose: () => void;
    start?: ReactNode;
}) {
    const skipByDefault = defaultAnswer === 'skip';

    return (
        <DialogShell
            label="Criar despesa associada"
            title={title}
            description={description}
            onClose={() => !processing && onClose()}
            start={start}
            end={
                <>
                    <Button type="button" variant="outline" disabled={processing} onClick={onSkip} autoFocus={skipByDefault}>
                        {skipLabel}
                    </Button>
                    <Button
                        type={skipByDefault ? 'button' : 'submit'}
                        form={skipByDefault ? undefined : 'linked-expense-form'}
                        disabled={processing}
                        onClick={skipByDefault ? onAccept : undefined}
                        autoFocus={!skipByDefault}
                    >
                        <span className="sm:hidden">{acceptLabelShort}</span>
                        <span className="hidden sm:inline">{acceptLabel}</span>
                    </Button>
                </>
            }
        >
            <form
                id="linked-expense-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!skipByDefault) {
                        onAccept();
                    }
                }}
            >
                <FormCard className="grid gap-4 border-0 p-0 shadow-none md:p-0">
                    <FormField label="Descrição" htmlFor="linked_expense_description">
                        <Input
                            id="linked_expense_description"
                            value={offer.description}
                            onChange={(e) => onOfferChange({ ...offer, description: e.target.value })}
                        />
                        <InputError message={errors['expense.description']} />
                    </FormField>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <FormField label="Valor (€)" htmlFor="linked_expense_amount">
                            <Input
                                id="linked_expense_amount"
                                inputMode="decimal"
                                value={offer.amount}
                                onChange={(e) => onOfferChange({ ...offer, amount: e.target.value })}
                            />
                            <InputError message={errors['expense.amount']} />
                        </FormField>
                        <FormField label="IVA" htmlFor="linked_expense_vat_rate">
                            <select
                                id="linked_expense_vat_rate"
                                className={selectClass}
                                value={offer.vat_rate}
                                onChange={(e) => onOfferChange({ ...offer, vat_rate: e.target.value })}
                            >
                                <option value="0">0%</option>
                                <option value="23">23%</option>
                            </select>
                            <InputError message={errors['expense.vat_rate']} />
                        </FormField>
                        <FormField label="Tipo" htmlFor="linked_expense_kind">
                            <select
                                id="linked_expense_kind"
                                className={selectClass}
                                value={offer.kind}
                                onChange={(e) => onOfferChange({ ...offer, kind: e.target.value })}
                            >
                                <option value="fixed">Fixa</option>
                                <option value="variable">Variável</option>
                                <option value="other">Outra</option>
                            </select>
                            <InputError message={errors['expense.kind']} />
                        </FormField>
                    </div>
                </FormCard>
            </form>
        </DialogShell>
    );
}
