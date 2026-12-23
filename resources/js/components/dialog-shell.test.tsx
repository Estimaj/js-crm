// @vitest-environment jsdom
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import DialogShell from './dialog-shell';

// jsdom lacks what Radix measures a popover with.
beforeAll(() => {
    globalThis.ResizeObserver = class {
        observe() {}
        unobserve() {}
        disconnect() {}
    };
});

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

/** Like Financeiro: a row's button, a page button and the date picker, whose popover also has `role="dialog"`. */
function PageWithPicker() {
    const [open, setOpen] = useState(false);
    const [picking, setPicking] = useState(false);

    return (
        <>
            <button type="button" onClick={() => setOpen(true)}>
                Editar
            </button>
            <button type="button" onClick={() => setPicking(true)}>
                Escolher datas
            </button>
            <button type="button" onClick={() => setOpen(true)}>
                Registar
            </button>
            <Popover open={picking}>
                <PopoverTrigger>Período</PopoverTrigger>
                <PopoverContent aria-label="Escolher período" />
            </Popover>
            {open && <DialogShell label="Janela" title="Despesa" description="Uma janela" onClose={() => setOpen(false)} end={null} />}
        </>
    );
}

function openDialog(name = 'Abrir'): HTMLElement {
    const opener = screen.getByRole('button', { name });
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

    it('goes back to the control that opened it when a popover was open at the time', async () => {
        render(<PageWithPicker />);
        const row = openDialog('Editar');
        fireEvent.keyDown(screen.getByRole('dialog', { name: 'Despesa' }), { key: 'Escape' });
        await waitFor(() => expect(document.activeElement).toBe(row));

        fireEvent.click(screen.getByRole('button', { name: 'Escolher datas' }));
        expect(screen.getByRole('dialog', { name: 'Escolher período' })).toBeTruthy();
        const opener = openDialog('Registar');
        fireEvent.keyDown(screen.getByRole('dialog', { name: 'Despesa' }), { key: 'Escape' });

        await waitFor(() => expect(document.activeElement).toBe(opener));
    });
});
