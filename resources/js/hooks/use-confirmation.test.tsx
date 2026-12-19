// @vitest-environment jsdom
import { router } from '@inertiajs/react';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useConfirmation } from './use-confirmation';

// The request goes to this spy and never reaches the network. It hands back the options the hook passed, so a test can finish the request.
const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);

beforeEach(() => visit.mockClear());

afterEach(cleanup);

function Harness({ tone }: { tone?: 'destructive' | 'neutral' }) {
    const { ask, errorFor, dialog } = useConfirmation();

    return (
        <div>
            <button
                type="button"
                onClick={() =>
                    ask({
                        key: 7,
                        label: 'Arquivar serviço',
                        title: 'Arquivar "Corte"?',
                        description: 'Deixa de aparecer na lista.',
                        confirmLabel: 'Arquivar',
                        tone,
                        run: (callbacks) => router.delete('/services/7', { ...callbacks, preserveScroll: true }),
                    })
                }
            >
                Abrir
            </button>
            <p>{errorFor(7)}</p>
            {dialog}
        </div>
    );
}

const sentOptions = () => {
    expect(visit).toHaveBeenCalledTimes(1);

    return visit.mock.calls[0][1]!;
};

describe('useConfirmation', () => {
    it('opens nothing until asked, and sends nothing until confirmed', () => {
        render(<Harness />);

        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Abrir' }));

        expect(screen.getByRole('dialog')).toBeTruthy();
        expect(visit).not.toHaveBeenCalled();
    });

    it('cancelling closes the dialog and sends nothing', () => {
        render(<Harness />);
        fireEvent.click(screen.getByRole('button', { name: 'Abrir' }));

        fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(visit).not.toHaveBeenCalled();
    });

    it('sends the request on confirm, with both buttons disabled until it finishes, then closes', () => {
        render(<Harness />);
        fireEvent.click(screen.getByRole('button', { name: 'Abrir' }));
        fireEvent.click(screen.getByRole('button', { name: 'Arquivar' }));

        const options = sentOptions();

        expect(options.method).toBe('delete');
        expect(visit.mock.calls[0][0]).toBe('/services/7');

        act(() => options.onStart?.({} as never));

        expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Arquivar' }).disabled).toBe(true);
        expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Cancelar' }).disabled).toBe(true);

        act(() => options.onFinish?.({} as never));

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('closes on a refusal and keeps its message for the record', () => {
        render(<Harness />);
        fireEvent.click(screen.getByRole('button', { name: 'Abrir' }));
        fireEvent.click(screen.getByRole('button', { name: 'Arquivar' }));

        const options = sentOptions();

        act(() => {
            options.onStart?.({} as never);
            options.onError?.({ reversal: 'Este movimento já foi revertido.' });
            options.onFinish?.({} as never);
        });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(screen.getByText('Este movimento já foi revertido.')).toBeTruthy();
    });

    it('forgets an old refusal when asked again', () => {
        render(<Harness />);
        fireEvent.click(screen.getByRole('button', { name: 'Abrir' }));
        fireEvent.click(screen.getByRole('button', { name: 'Arquivar' }));

        const options = sentOptions();

        act(() => {
            options.onError?.({ reversal: 'Recusado.' });
            options.onFinish?.({} as never);
        });
        fireEvent.click(screen.getByRole('button', { name: 'Abrir' }));

        expect(screen.queryByText('Recusado.')).toBeNull();
    });

    it('returns focus to the control that opened it', async () => {
        render(<Harness />);

        const opener = screen.getByRole('button', { name: 'Abrir' });
        opener.focus();
        fireEvent.click(opener);
        fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));

        await vi.waitFor(() => expect(document.activeElement).toBe(opener));
    });

    it('returns focus to the clicked button even when the click did not focus it, as in Safari', async () => {
        function SafariHarness() {
            const { ask, dialog } = useConfirmation();

            return (
                <div>
                    <button
                        type="button"
                        onClick={(event) =>
                            ask({
                                key: 1,
                                label: 'Apagar compra',
                                title: 'Apagar esta compra?',
                                confirmLabel: 'Apagar',
                                opener: event.currentTarget,
                                run: (callbacks) => router.delete('/purchases/1', callbacks),
                            })
                        }
                    >
                        Apagar
                    </button>
                    {dialog}
                </div>
            );
        }

        render(<SafariHarness />);

        // A mouse click on a button in Safari leaves focus on the page body.
        const opener = screen.getByRole('button', { name: 'Apagar' });
        (document.activeElement as HTMLElement | null)?.blur();
        fireEvent.click(opener);
        fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));

        await vi.waitFor(() => expect(document.activeElement).toBe(opener));
    });
});
