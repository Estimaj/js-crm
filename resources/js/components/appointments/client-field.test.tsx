// @vitest-environment jsdom
import type { DuplicateCheck } from '@/hooks/use-duplicate-client-check';
import type { ClientOption } from '@/types';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import ClientField from './client-field';

// jsdom lacks what Radix and cmdk measure and scroll with.
beforeAll(() => {
    globalThis.ResizeObserver = class {
        observe() {}
        unobserve() {}
        disconnect() {}
    };
    Element.prototype.scrollIntoView = () => {};
});

afterEach(cleanup);

const clients: ClientOption[] = [
    { id: 1, name: 'Ana Pereira', phone: '961111111', colour_formula: null },
    { id: 2, name: 'João Mendes', phone: '912 345 678', colour_formula: null },
    { id: 3, name: 'Maria Silva', phone: '(93) 222-3333', colour_formula: null },
];

const noDuplicates: DuplicateCheck = {
    flags: { name: false, phone: false },
    markChanged: () => undefined,
    leftField: () => undefined,
    resetTo: () => undefined,
};

const duplicateName: DuplicateCheck = { ...noDuplicates, flags: { name: true, phone: false } };
const duplicatePhone: DuplicateCheck = { ...noDuplicates, flags: { name: false, phone: true } };

function renderField(
    props: {
        clientId?: number | '';
        clients?: ClientOption[];
        newClient?: boolean;
        errors?: { new_client_name?: string; new_client_phone?: string };
        duplicates?: DuplicateCheck;
    } = {},
) {
    const onPickClient = vi.fn();
    const onPickNewClient = vi.fn();

    render(
        <ClientField
            clients={props.clients ?? clients}
            clientId={props.clientId ?? ''}
            newClient={props.newClient ?? false}
            newClientName=""
            newClientPhone=""
            errors={props.errors ?? {}}
            duplicates={props.duplicates ?? noDuplicates}
            onPickClient={onPickClient}
            onPickNewClient={onPickNewClient}
            onNewClientName={() => undefined}
            onNewClientPhone={() => undefined}
        />,
    );

    return { onPickClient, onPickNewClient };
}

const open = () => fireEvent.click(screen.getByRole('combobox', { name: 'Cliente' }));
const searchBox = () => screen.getByPlaceholderText('Pesquisar cliente…');
const type = (text: string) => fireEvent.change(searchBox(), { target: { value: text } });
const press = (key: string) => fireEvent.keyDown(searchBox(), { key });
const rows = () => screen.getAllByRole('option').map((row) => row.textContent ?? '');

// The text of the row the highlight rests on, or null when it rests on none.
const highlighted = () => screen.queryAllByRole('option').find((row) => row.getAttribute('aria-selected') === 'true')?.textContent ?? null;

describe('ClientField highlight with nothing typed', () => {
    it('rests on no row when no Client is chosen, so Enter picks nothing', () => {
        const { onPickClient, onPickNewClient } = renderField();

        open();
        press('Enter');

        expect(highlighted()).toBeNull();
        expect(onPickClient).not.toHaveBeenCalled();
        expect(onPickNewClient).not.toHaveBeenCalled();
    });

    it('rests on the chosen Client, so Enter keeps it', () => {
        const { onPickClient, onPickNewClient } = renderField({ clientId: 2 });

        open();

        expect(highlighted()).toContain('João Mendes');

        press('Enter');

        expect(onPickClient).not.toHaveBeenCalled();
        expect(onPickNewClient).not.toHaveBeenCalled();
    });

    it('rests on "+ Novo cliente" when it is the chosen value, so Enter keeps it', () => {
        const { onPickClient, onPickNewClient } = renderField({ newClient: true });

        open();

        expect(highlighted()).toBe('+ Novo cliente');

        press('Enter');

        expect(onPickClient).not.toHaveBeenCalled();
        expect(onPickNewClient).not.toHaveBeenCalled();
    });

    it('returns to the chosen Client when the search is cleared', () => {
        renderField({ clientId: 2 });

        open();
        type('maria');
        type('');

        expect(highlighted()).toContain('João Mendes');
    });
});

describe('ClientField highlight once staff type', () => {
    it('rests on the first Client the search matches, so Enter picks it', () => {
        const { onPickClient, onPickNewClient } = renderField();

        open();
        type('a');

        expect(highlighted()).toContain('Ana Pereira');

        type('silva');

        expect(highlighted()).toContain('Maria Silva');

        press('Enter');

        expect(onPickClient).toHaveBeenCalledExactlyOnceWith('3');
        expect(onPickNewClient).not.toHaveBeenCalled();
    });

    it('moves off the chosen Client onto the first match', () => {
        renderField({ clientId: 2 });

        open();
        type('maria');

        expect(highlighted()).toContain('Maria Silva');
    });

    it('rests on "+ Novo cliente" when no Client matches, so Enter picks it with the search text', () => {
        const { onPickClient, onPickNewClient } = renderField();

        open();
        type('Zélia');

        expect(rows()).toEqual(['+ Novo cliente']);
        expect(highlighted()).toBe('+ Novo cliente');

        press('Enter');

        expect(onPickNewClient).toHaveBeenCalledExactlyOnceWith('Zélia');
        expect(onPickClient).not.toHaveBeenCalled();
    });

    it('rests on "+ Novo cliente" when no Client matches even if one is chosen', () => {
        renderField({ clientId: 2 });

        open();
        type('Zélia');

        expect(highlighted()).toBe('+ Novo cliente');
    });
});

describe('ClientField "+ Novo cliente" row', () => {
    it('is the first row and is reached with the arrow keys', () => {
        const { onPickClient, onPickNewClient } = renderField();

        open();

        expect(rows()[0]).toBe('+ Novo cliente');

        press('ArrowDown');

        expect(highlighted()).toBe('+ Novo cliente');

        press('Enter');

        expect(onPickNewClient).toHaveBeenCalledExactlyOnceWith('');
        expect(onPickClient).not.toHaveBeenCalled();
    });

    it('is reached with the arrow keys while a search has matches', () => {
        const { onPickClient, onPickNewClient } = renderField();

        open();
        type('silva');

        expect(highlighted()).toContain('Maria Silva');

        press('ArrowUp');

        expect(highlighted()).toBe('+ Novo cliente');

        press('Enter');

        expect(onPickNewClient).toHaveBeenCalledExactlyOnceWith('silva');
        expect(onPickClient).not.toHaveBeenCalled();
    });

    it('is reached from the chosen Client with the arrow keys', () => {
        renderField({ clientId: 1 });

        open();
        press('ArrowUp');

        expect(highlighted()).toBe('+ Novo cliente');
    });
});

describe('ClientField list filter', () => {
    it('lists every Client, after "+ Novo cliente", with nothing typed', () => {
        renderField();

        open();

        expect(rows()).toEqual(['+ Novo cliente', 'Ana Pereira · 961111111', 'João Mendes · 912 345 678', 'Maria Silva · (93) 222-3333']);
    });

    it('ignores accents in the search and in the name', () => {
        renderField();

        open();
        type('joao');

        expect(rows()).toEqual(['+ Novo cliente', 'João Mendes · 912 345 678']);

        type('JOÃO');

        expect(rows()).toEqual(['+ Novo cliente', 'João Mendes · 912 345 678']);
    });

    it('ignores the phone punctuation and spacing of a digits search', () => {
        renderField();

        open();
        type('912-345');

        expect(rows()).toEqual(['+ Novo cliente', 'João Mendes · 912 345 678']);

        type('(93) 2223');

        expect(rows()).toEqual(['+ Novo cliente', 'Maria Silva · (93) 222-3333']);
    });

    it('does not match the phone when the search has letters', () => {
        renderField();

        open();
        type('ana 9');

        expect(rows()).toEqual(['+ Novo cliente']);
    });

    it('keeps only "+ Novo cliente" and the empty text when nothing matches', () => {
        renderField();

        open();
        type('xyz');

        expect(rows()).toEqual(['+ Novo cliente']);
        expect(screen.getByText('Nenhum cliente encontrado.')).toBeTruthy();
    });
});

describe('ClientField opening', () => {
    it('opens with the full list and the chosen Client highlighted, not filtered by it', () => {
        renderField({ clientId: 3 });

        open();

        expect(rows()).toHaveLength(4);
        expect(searchBox()).toHaveProperty('value', '');
        expect(highlighted()).toContain('Maria Silva');
    });

    it('opens on the chosen Client again after a search was abandoned', () => {
        renderField({ clientId: 3 });

        open();
        type('ana');
        press('Escape');
        open();

        expect(rows()).toHaveLength(4);
        expect(searchBox()).toHaveProperty('value', '');
        expect(highlighted()).toContain('Maria Silva');
    });
});

describe('ClientField duplicate hint and required error', () => {
    it('shows the duplicate warning under Nome when the name matches an active Client', () => {
        renderField({ newClient: true, duplicates: duplicateName });

        expect(screen.getByText('Cliente já existente')).toBeTruthy();
    });

    it('shows the required error under Nome in place of the duplicate warning', () => {
        renderField({ newClient: true, errors: { new_client_name: 'Indique o nome.' }, duplicates: duplicateName });

        expect(screen.getByText('Indique o nome.')).toBeTruthy();
        expect(screen.queryByText('Cliente já existente')).toBeNull();
    });

    it('shows the duplicate warning under Telefone when the phone matches an active Client', () => {
        renderField({ newClient: true, duplicates: duplicatePhone });

        expect(screen.getByText('Cliente já existente')).toBeTruthy();
    });

    it('shows the required error under Telefone in place of the duplicate warning', () => {
        renderField({ newClient: true, errors: { new_client_phone: 'Indique o telefone.' }, duplicates: duplicatePhone });

        expect(screen.getByText('Indique o telefone.')).toBeTruthy();
        expect(screen.queryByText('Cliente já existente')).toBeNull();
    });
});
