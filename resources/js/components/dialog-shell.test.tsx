// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import DialogShell from './dialog-shell';

afterEach(cleanup);

function Page() {
    const [open, setOpen] = useState<'first' | 'second' | null>(null);

    return (
        <>
            <button type="button" onClick={() => setOpen('first')}>
                Abrir
            </button>
            {open !== null && (
                <DialogShell key={open} label="Janela" title={open} description="Uma janela" onClose={() => setOpen(null)} end={null}>
                    {/* Like the Linked expense offer: `autoFocus` runs before Radix watches focus, so Radix does not pull it back. */}
                    <button type="button" autoFocus={open === 'second'} onClick={() => setOpen('second')}>
                        Continuar
                    </button>
                </DialogShell>
            )}
        </>
    );
}

function openDialog(): HTMLElement {
    const opener = screen.getByRole('button', { name: 'Abrir' });
    opener.focus();
    fireEvent.click(opener);

    return opener;
}

describe('DialogShell focus', () => {
    it('goes back to the control that opened it', async () => {
        render(<Page />);
        const opener = openDialog();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        await waitFor(() => expect(document.activeElement).toBe(opener));
    });

    it('goes back to the first opener when one dialog took the place of another', async () => {
        render(<Page />);
        const opener = openDialog();

        screen.getByRole('button', { name: 'Continuar' }).focus();
        fireEvent.click(screen.getByRole('button', { name: 'Continuar' }));
        await waitFor(() => expect(screen.getByRole('heading', { name: 'second' })).toBeTruthy());
        // The first dialog hands focus back in a timeout, after the second one has already taken it.
        await new Promise((resolve) => setTimeout(resolve, 20));
        expect(screen.getByRole('dialog').contains(document.activeElement)).toBe(true);

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        await waitFor(() => expect(document.activeElement).toBe(opener));
    });
});
