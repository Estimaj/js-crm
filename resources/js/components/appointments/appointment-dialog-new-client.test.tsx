// @vitest-environment jsdom
import type { ClientOption } from '@/types';
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppointmentDialog from './appointment-dialog';

// ClientField is replaced by a stub that hands the dialog's handlers to the test, so a phone search can be picked while Nome already holds
// text. The real field never does that: it picks the row again only while Nome and Telefone are both blank.
type Props = {
    newClientName: string;
    newClientPhone: string;
    onPickNewClient: (typed: string) => void;
    onNewClientName: (value: string) => void;
    onNewClientPhone: (value: string) => void;
};

let latest: Props;

vi.mock('@/components/appointments/client-field', () => ({
    default: (props: Props) => {
        latest = props;

        return (
            <>
                <input aria-label="Nome" value={props.newClientName} readOnly />
                <input aria-label="Telefone" value={props.newClientPhone} readOnly />
            </>
        );
    },
}));

afterEach(cleanup);

const clients: ClientOption[] = [{ id: 1, name: 'Maria Silva', phone: '912345678', colour_formula: null }];

function open() {
    render(
        <AppointmentDialog
            appointment={null}
            initial={{ date: '2026-03-02', time: '10:00' }}
            clients={clients}
            services={[]}
            onClose={() => undefined}
        />,
    );
}

const value = (label: string) => screen.getByLabelText<HTMLInputElement>(label).value;

describe('AppointmentDialog "+ Novo cliente" pick', () => {
    it('fills Nome with a name search and keeps Telefone', () => {
        open();
        act(() => latest.onNewClientPhone('931222333'));
        act(() => latest.onPickNewClient('Ana Reis'));

        expect(value('Nome')).toBe('Ana Reis');
        expect(value('Telefone')).toBe('931222333');
    });

    it('fills Telefone with a phone search and keeps Nome', () => {
        open();
        act(() => latest.onNewClientName('Rita'));
        act(() => latest.onPickNewClient('931 222 333'));

        expect(value('Telefone')).toBe('931 222 333');
        expect(value('Nome')).toBe('Rita');
    });

    it('treats a search that mixes letters and digits as a name', () => {
        open();
        act(() => latest.onPickNewClient('Ana 2'));

        expect(value('Nome')).toBe('Ana 2');
        expect(value('Telefone')).toBe('');
    });
});
