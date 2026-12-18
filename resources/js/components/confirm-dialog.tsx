import DialogShell from '@/components/dialog-shell';
import { Button } from '@/components/ui/button';
import { useRef } from 'react';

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
    const cancelRef = useRef<HTMLButtonElement>(null);
    const confirmRef = useRef<HTMLButtonElement>(null);

    return (
        <DialogShell
            label={label}
            title={title}
            description={description ?? label}
            showDescription={description !== undefined}
            onClose={() => !processing && onCancel()}
            onOpenAutoFocus={(event) => {
                // Set here, not with `autoFocus`: opened from a row menu, the menu's own focus handling would otherwise leave it on the first button.
                event.preventDefault();
                (destructive ? cancelRef : confirmRef).current?.focus();
            }}
            onCloseAutoFocus={onCloseAutoFocus}
            end={
                <>
                    <Button ref={cancelRef} type="button" variant="outline" disabled={processing} onClick={onCancel}>
                        Cancelar
                    </Button>
                    <Button
                        ref={confirmRef}
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={processing}
                        onClick={onConfirm}
                    >
                        {confirmLabel}
                    </Button>
                </>
            }
        />
    );
}
