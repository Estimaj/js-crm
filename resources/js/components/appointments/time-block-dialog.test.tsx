// @vitest-environment jsdom
import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import TimeBlockDialog, { type TimeBlockItem } from './time-block-dialog';

// The dialog saves through Inertia's router. Its requests go to this spy and never reach the network.
const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);

beforeEach(() => visit.mockClear());

afterEach(cleanup);

const initial = { date: '2026-03-02', time: '10:00' };

const timedBlock: TimeBlockItem = {
    id: 7,
    date: '2026-03-02',
    start: 600,
    duration_minutes: 120,
    reason: 'Formação',
    all_day: false,
    start_date: '2026-03-02',
    start_time: '10:00',
    end_date: '2026-03-03',
    end_time: '12:00',
};

const allDayBlock: TimeBlockItem = {
    ...timedBlock,
    start: 0,
    duration_minutes: 1440,
    all_day: true,
    start_time: '00:00',
    end_time: '00:00',
};

function renderDialog(block: TimeBlockItem | null = null) {
    render(<TimeBlockDialog block={block} initial={initial} onClose={() => undefined} />);
}

const field = (label: string) => screen.getByLabelText<HTMLInputElement>(label);
const queryField = (label: string) => screen.queryByLabelText<HTMLInputElement>(label);
const setField = (label: string, value: string) => fireEvent.change(field(label), { target: { value } });
const save = () => fireEvent.click(screen.getByRole('button', { name: 'Guardar' }));

// What the dialog last asked the router to send.
function sent() {
    expect(visit).toHaveBeenCalledTimes(1);

    const [url, options] = visit.mock.calls[0];

    return { url, method: options?.method, data: options?.data };
}

describe('TimeBlockDialog fields', () => {
    it('starts the end date as the start date on a new Time block', () => {
        renderDialog();

        expect(field('Data').value).toBe('2026-03-02');
        expect(field('Data de fim').value).toBe('2026-03-02');
    });

    it('shows the start and end time when the block is timed', () => {
        renderDialog();

        expect(field('Início').value).toBe('10:00');
        expect(field('Fim').value).toBe('');
    });

    it('labels the end date "Até ao dia" and hides the times when the block is all day', () => {
        renderDialog();

        fireEvent.click(screen.getByLabelText('Dia inteiro'));

        expect(field('Até ao dia').value).toBe('2026-03-02');
        expect(queryField('Data de fim')).toBeNull();
        expect(queryField('Início')).toBeNull();
        expect(queryField('Fim')).toBeNull();
    });

    it('opens an all-day Time block with the "Até ao dia" label and no times', () => {
        renderDialog(allDayBlock);

        expect(field('Até ao dia').value).toBe('2026-03-03');
        expect(queryField('Início')).toBeNull();
        expect(queryField('Fim')).toBeNull();
    });
});

describe('TimeBlockDialog save', () => {
    it('sends the start and end time of a timed block', () => {
        renderDialog();

        setField('Fim', '12:30');
        save();

        expect(sent()).toMatchObject({
            url: '/appointments/time-blocks',
            method: 'post',
            data: { all_day: false, date: '2026-03-02', end_date: '2026-03-02', start_time: '10:00', end_time: '12:30' },
        });
    });

    it('sends no end time for an all-day block', () => {
        renderDialog();

        fireEvent.click(screen.getByLabelText('Dia inteiro'));
        setField('Até ao dia', '2026-03-04');
        save();

        expect(sent()).toMatchObject({
            url: '/appointments/time-blocks',
            method: 'post',
            data: { all_day: true, date: '2026-03-02', end_date: '2026-03-04', end_time: '' },
        });
    });

    it('sends no end time when Dia inteiro is ticked after a Fim was typed', () => {
        renderDialog();

        setField('Fim', '12:30');
        fireEvent.click(screen.getByLabelText('Dia inteiro'));
        save();

        expect(sent()).toMatchObject({
            url: '/appointments/time-blocks',
            method: 'post',
            data: { all_day: true, end_time: '' },
        });
    });

    it('shows an empty Fim when Dia inteiro is ticked and then unticked again', () => {
        renderDialog();

        setField('Fim', '12:30');
        fireEvent.click(screen.getByLabelText('Dia inteiro'));
        fireEvent.click(screen.getByLabelText('Dia inteiro'));

        expect(field('Fim').value).toBe('');
    });

    it('sends no end time when an existing all-day block is saved', () => {
        renderDialog(allDayBlock);

        save();

        expect(sent()).toMatchObject({
            url: '/appointments/time-blocks/7',
            method: 'put',
            data: { all_day: true, end_date: '2026-03-03', end_time: '' },
        });
    });

    it('sends the start and end time when an existing timed block is saved', () => {
        renderDialog(timedBlock);

        save();

        expect(sent()).toMatchObject({
            url: '/appointments/time-blocks/7',
            method: 'put',
            data: { all_day: false, start_time: '10:00', end_time: '12:00', end_date: '2026-03-03', reason: 'Formação' },
        });
    });
});
