import DialogShell from '@/components/dialog-shell';
import { Button } from '@/components/ui/button';

/**
 * The one confirmation for deleting, archiving or otherwise changing a record: the title names the record, the description says what will happen.
 * A `destructive` confirmation gives focus to Cancel, a `neutral` one to the confirm button.
 * While `processing` both buttons are disabled and Escape and the close button do nothing; otherwise they cancel.
 */
export default function ConfirmDialog({
    label,
    title,
    description,
    confirmLabel,
    tone = 'destructive',
    processing = false,
    onConfirm,
    onCancel,
    onCloseAutoFocus,
}: {
    label: string;
    title: string;
    description?: string;
    confirmLabel: string;
    tone?: 'destructive' | 'neutral';
    processing?: boolean;
    onConfirm: () => void;
    onCancel: () => void;
    onCloseAutoFocus?: (event: Event) => void;
}) {
    const destructive = tone === 'destructive';

    return (
        <DialogShell
            label={label}
            title={title}
            description={description ?? label}
            showDescription={description !== undefined}
            onClose={() => !processing && onCancel()}
            onCloseAutoFocus={onCloseAutoFocus}
            end={
                <>
                    <Button type="button" variant="outline" disabled={processing} onClick={onCancel} autoFocus={destructive}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={processing}
                        onClick={onConfirm}
                        autoFocus={!destructive}
                    >
                        {confirmLabel}
                    </Button>
                </>
            }
        />
    );
}
