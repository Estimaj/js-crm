import DialogShell from '@/components/appointments/dialog-shell';
import { Button } from '@/components/ui/button';
import { type ReactNode } from 'react';

/**
 * Asks whether to delete an Obligation's Despesa associada too, when the Obligation is deleted or its amount is cleared.
 * Keep is the default: it has focus, and closing the dialog does nothing.
 */
export default function DeleteLinkedExpenseDialog({
    title,
    description,
    processing,
    keepLabel,
    deleteLabel,
    onKeep,
    onDelete,
    onClose,
    start,
}: {
    title: string;
    description: ReactNode;
    processing: boolean;
    keepLabel: string;
    deleteLabel: string;
    onKeep: () => void;
    onDelete: () => void;
    onClose: () => void;
    start?: ReactNode;
}) {
    return (
        <DialogShell
            label="Apagar despesa associada"
            title={title}
            description="A despesa associada é a despesa criada a partir desta obrigação."
            onClose={() => !processing && onClose()}
            start={start}
            end={
                <>
                    <Button type="button" variant="outline" disabled={processing} onClick={onDelete}>
                        {deleteLabel}
                    </Button>
                    <Button type="button" disabled={processing} onClick={onKeep} autoFocus>
                        {keepLabel}
                    </Button>
                </>
            }
        >
            <p className="text-sm">{description}</p>
        </DialogShell>
    );
}
