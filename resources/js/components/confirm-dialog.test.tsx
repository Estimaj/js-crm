// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ConfirmDialog from './confirm-dialog';

afterEach(cleanup);

function renderDialog(props: Partial<Parameters<typeof ConfirmDialog>[0]> = {}) {
    const onConfirm = vi.fn();
    const onCancel = vi.fn();

    render(
        <ConfirmDialog
            label="Arquivar cliente"
            title='Arquivar "Maria"?'
            description="Deixa de aparecer na lista, mas o histórico é mantido."
            confirmLabel="Arquivar"
            onConfirm={onConfirm}
            onCancel={onCancel}
            {...props}
        />,
    );

    return { onConfirm, onCancel };
}

describe('ConfirmDialog', () => {
    it('shows the label, the title naming the record and what will happen', () => {
        renderDialog();

        expect(screen.getByText('Arquivar cliente')).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'Arquivar "Maria"?' })).toBeTruthy();
        expect(screen.getByText('Deixa de aparecer na lista, mas o histórico é mantido.')).toBeTruthy();
    });

    it('has a confirm button with the given label and a Cancelar button', () => {
        renderDialog({ confirmLabel: 'Apagar' });

        expect(screen.getByRole('button', { name: 'Apagar' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Cancelar' })).toBeTruthy();
    });

    it('confirms only when the confirm button is pressed', () => {
        const { onConfirm, onCancel } = renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Arquivar' }));

        expect(onConfirm).toHaveBeenCalledTimes(1);
        expect(onCancel).not.toHaveBeenCalled();
    });

    it('cancels with the Cancelar button, without confirming', () => {
        const { onConfirm, onCancel } = renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));

        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('cancels with Escape, without confirming', () => {
        const { onConfirm, onCancel } = renderDialog();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('cancels with the close button, without confirming', () => {
        const { onConfirm, onCancel } = renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Fechar' }));

        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('disables both buttons while processing, and Escape and the close button do nothing', () => {
        const { onConfirm, onCancel } = renderDialog({ processing: true });

        expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Arquivar' }).disabled).toBe(true);
        expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Cancelar' }).disabled).toBe(true);

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        fireEvent.click(screen.getByRole('button', { name: 'Fechar' }));

        expect(onCancel).not.toHaveBeenCalled();
        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('gives initial focus to Cancelar when destructive', () => {
        renderDialog({ tone: 'destructive' });

        expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Cancelar' }));
    });

    it('is destructive by default', () => {
        renderDialog();

        expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Cancelar' }));
    });

    it('gives initial focus to the confirm button when neutral', () => {
        renderDialog({ tone: 'neutral', confirmLabel: 'Confirmar compra' });

        expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Confirmar compra' }));
    });

    it('works with no description, naming the dialog from the label for screen readers', () => {
        renderDialog({ description: undefined, title: 'Remover este bloqueio de horário?', label: 'Remover bloqueio' });

        expect(screen.getByRole('heading', { name: 'Remover este bloqueio de horário?' })).toBeTruthy();
        expect(screen.getByRole('dialog').getAttribute('aria-describedby')).not.toBeNull();
    });

    it('keeps Tab inside the dialog', () => {
        renderDialog();

        const dialog = screen.getByRole('dialog');
        const cancel = screen.getByRole('button', { name: 'Cancelar' });

        fireEvent.keyDown(cancel, { key: 'Tab' });
        fireEvent.keyDown(cancel, { key: 'Tab', shiftKey: true });

        expect(dialog.contains(document.activeElement)).toBe(true);
    });
});
