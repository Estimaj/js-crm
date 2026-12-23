// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import InputError from './input-error';

afterEach(cleanup);

describe('InputError', () => {
    it('announces the message and ties it to the field above it', () => {
        render(
            <div>
                <label htmlFor="name">Nome</label>
                <input id="name" />
                <InputError message="O nome é obrigatório." />
            </div>,
        );

        const field = screen.getByLabelText('Nome');

        expect(screen.getByRole('alert').textContent).toBe('O nome é obrigatório.');
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(screen.getByRole('alert').id);
    });

    it('finds a field inside a wrapper, past a hidden input', () => {
        render(
            <div>
                <div>
                    <button type="button" role="combobox" aria-expanded="false" aria-controls="list" aria-label="Fornecedor" />
                    <input aria-hidden tabIndex={-1} />
                </div>
                <InputError message="Escolha um fornecedor." />
            </div>,
        );

        expect(screen.getByRole('combobox').getAttribute('aria-describedby')).toBe(screen.getByRole('alert').id);
    });

    it('leaves the field as it was once the message goes', () => {
        const form = (message?: string) => (
            <div>
                <input aria-label="Nome" aria-describedby="hint" />
                <InputError message={message} />
            </div>
        );
        const { rerender } = render(form('O nome é obrigatório.'));
        const field = screen.getByLabelText('Nome');

        expect(field.getAttribute('aria-describedby')).toBe(`hint ${screen.getByRole('alert').id}`);

        rerender(form());

        expect(screen.queryByRole('alert')).toBeNull();
        expect(field.getAttribute('aria-describedby')).toBe('hint');
        expect(field.getAttribute('aria-invalid')).toBeNull();
    });

    it('describes the fieldset when the message is about several fields', () => {
        render(
            <fieldset>
                <legend>Dias</legend>
                <div>
                    <input type="checkbox" aria-label="Segunda" />
                    <input type="checkbox" aria-label="Terça" />
                </div>
                <InputError message="Escolha um dia." />
            </fieldset>,
        );

        const group = screen.getByRole('group', { name: 'Dias' });

        expect(group.getAttribute('aria-describedby')).toBe(screen.getByRole('alert').id);
        expect(group.getAttribute('aria-invalid')).toBeNull();
        expect(screen.getByLabelText('Segunda').getAttribute('aria-invalid')).toBeNull();
    });

    it('marks no field when the message has none above it', () => {
        render(
            <div>
                <strong>Cabelo</strong>
                <InputError message="Tem 2 serviços ativos." />
                <input aria-label="Outro" />
            </div>,
        );

        expect(screen.getByRole('alert')).toBeTruthy();
        expect(screen.getByLabelText('Outro').getAttribute('aria-invalid')).toBeNull();
    });
});
