import ConfirmDialog from '@/components/confirm-dialog';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';

type VisitOptions = NonNullable<Parameters<typeof router.visit>[1]>;

/** The visit callbacks the hook owns: spread them into the router call. A page adds its own `onSuccess` and the like beside them. */
export type ConfirmationCallbacks = Required<Pick<VisitOptions, 'onStart' | 'onError' | 'onFinish'>>;

export interface Confirmation {
    /** Identifies the record, so its row can show the message when the server refuses. */
    key: string | number;
    label: string;
    title: string;
    description?: string;
    confirmLabel: string;
    tone?: 'destructive' | 'neutral';
    /** The clicked control, for a plain button: Safari does not focus a button on click, so the page cannot say which one it was. A row menu's item needs none. */
    opener?: HTMLElement | null;
    /** Sends the request: `router.delete(url, { ...callbacks, preserveScroll: true })`. */
    run: (callbacks: ConfirmationCallbacks) => void;
}

/**
 * Where focus goes when the dialog closes: the control that opened it. A plain button passes itself as `opener`; otherwise it is read from the page. A control inside a row menu is gone by then,
 * so that case goes back to the menu's own button, which Radix names in the menu's `aria-labelledby`.
 */
function openerOf(): HTMLElement | null {
    const active = document.activeElement;

    if (!(active instanceof HTMLElement)) {
        return null;
    }

    const triggerId = active.closest('[role="menu"]')?.getAttribute('aria-labelledby');

    return (triggerId ? document.getElementById(triggerId) : null) ?? active;
}

/**
 * Asks before a delete, an archive or the like, in the shared dialog. Call `ask` with the request and render `dialog` once.
 * Once the request has finished, whether it worked or the server refused it, the dialog closes.
 * A refusal's message is kept: `errorFor(key)` gives it for the record's row, until the next `ask`.
 */
export function useConfirmation(): {
    ask: (confirmation: Confirmation) => void;
    errorFor: (key: string | number) => string | undefined;
    dialog: ReactNode;
} {
    const [open, setOpen] = useState<{ confirmation: Confirmation; opener: HTMLElement | null } | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<{ key: string | number; message: string } | null>(null);

    const ask = (confirmation: Confirmation) => {
        setError(null);
        setOpen({ confirmation, opener: confirmation.opener ?? openerOf() });
    };

    const confirm = () => {
        if (open === null) {
            return;
        }

        const { key, run } = open.confirmation;

        run({
            onStart: () => setProcessing(true),
            onError: (errors) => setError({ key, message: Object.values(errors)[0] }),
            onFinish: () => {
                setProcessing(false);
                setOpen(null);
            },
        });
    };

    const dialog = open && (
        <ConfirmDialog
            label={open.confirmation.label}
            title={open.confirmation.title}
            description={open.confirmation.description}
            confirmLabel={open.confirmation.confirmLabel}
            tone={open.confirmation.tone}
            processing={processing}
            onConfirm={confirm}
            onCancel={() => setOpen(null)}
            onCloseAutoFocus={(event) => {
                event.preventDefault();
                open.opener?.focus();
            }}
        />
    );

    return { ask, errorFor: (key) => (error?.key === key ? error.message : undefined), dialog };
}
