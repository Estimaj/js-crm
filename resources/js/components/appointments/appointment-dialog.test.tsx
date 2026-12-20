// @vitest-environment jsdom
import { postJson } from '@/lib/post-json';
import type { ClientOption } from '@/types';
import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import AppointmentDialog, { type AppointmentItem, type ServiceOption } from './appointment-dialog';

// Requests from the dialog go to this mock and never reach the network. By default the duplicate check never resolves; the duplicate-check tests set a reply.
vi.mock('@/lib/post-json', () => ({ postJson: vi.fn(() => new Promise(() => undefined)) }));

// jsdom lacks what Radix and cmdk measure and scroll with.
beforeAll(() => {
    globalThis.ResizeObserver = class {
        observe() {}
        unobserve() {}
        disconnect() {}
    };
    Element.prototype.scrollIntoView = () => {};
});

// Each test starts with a check that never answers, and the duplicate-check tests set their own reply.
beforeEach(() => {
    vi.mocked(postJson).mockReset();
    vi.mocked(postJson).mockImplementation(() => new Promise(() => undefined));
});

afterEach(cleanup);

const clients: ClientOption[] = [
    { id: 1, name: 'Maria Silva', phone: '912345678', colour_formula: '6.1 + 20vol' },
    { id: 2, name: 'Joana Costa', phone: '961111111', colour_formula: null },
];

const services: ServiceOption[] = [
    { id: 10, name: 'Corte', category_name: 'Cabelo', duration_minutes: 45, price: '25,00', uses_colour_formula: false },
    { id: 20, name: 'Coloração', category_name: 'Cor', duration_minutes: 90, price: '60,00', uses_colour_formula: true },
    { id: 30, name: 'Madeixas', category_name: 'Cor', duration_minutes: 120, price: '85,00', uses_colour_formula: true },
];

const initial = { date: '2026-03-02', time: '10:00' };

const appointment: AppointmentItem = {
    id: 5,
    date: '2026-03-02',
    start: 600,
    duration_minutes: 45,
    lane: 0,
    lanes: 1,
    status: 'confirmed',
    client_id: 1,
    client_name: 'Maria Silva',
    service_id: 10,
    service_name: 'Corte',
    service_category_name: 'Cabelo',
    time: '10:00',
    price: '25,00',
    price_label: '25,00 €',
    uses_colour_formula: false,
    colour_formula: null,
    notes: null,
    payments: [],
    outstanding: '25,00',
    outstanding_label: '25,00 €',
    is_paid: false,
};

function renderDialog(props: { appointment?: AppointmentItem | null; clients?: ClientOption[]; clientId?: number; onClose?: () => void } = {}) {
    render(
        <AppointmentDialog
            appointment={props.appointment ?? null}
            initial={{ ...initial, clientId: props.clientId }}
            clients={props.clients ?? clients}
            services={services}
            onClose={props.onClose ?? (() => undefined)}
        />,
    );
}

const field = (label: string) => screen.getByLabelText<HTMLInputElement | HTMLTextAreaElement>(label);
const queryField = (label: string) => screen.queryByLabelText<HTMLInputElement | HTMLTextAreaElement>(label);

// Opens a searchable select, optionally types a search, and picks the row with this text.
function pick(selectLabel: 'Cliente' | 'Serviço', rowText: string, search = '') {
    fireEvent.click(screen.getByRole('combobox', { name: selectLabel }));

    if (search !== '') {
        fireEvent.change(screen.getByPlaceholderText(selectLabel === 'Cliente' ? 'Pesquisar cliente…' : 'Pesquisar serviço…'), {
            target: { value: search },
        });
    }

    fireEvent.click(screen.getByRole('option', { name: new RegExp(rowText) }));
}

// The text of the row the highlight rests on, or null when it rests on none.
const highlighted = () => screen.queryAllByRole('option').find((row) => row.getAttribute('aria-selected') === 'true')?.textContent ?? null;

describe('AppointmentDialog service pick', () => {
    it('refills the price and duration on a new Appointment', () => {
        renderDialog();

        pick('Serviço', 'Corte');

        expect(field('Preço (€)').value).toBe('25,00');
        expect(field('Duração (minutos)').value).toBe('45');
        expect(queryField('Fórmula de cor')).toBeNull();
    });

    it('refills the colour formula with the Client colour formula when the Service uses one', () => {
        renderDialog({ clientId: 1 });

        pick('Serviço', 'Coloração');

        expect(field('Preço (€)').value).toBe('60,00');
        expect(field('Duração (minutos)').value).toBe('90');
        expect(field('Fórmula de cor').value).toBe('6.1 + 20vol');
    });

    it('starts the colour formula blank when the Client has none', () => {
        renderDialog({ clientId: 2 });

        pick('Serviço', 'Coloração');

        expect(field('Fórmula de cor').value).toBe('');
    });

    it('replaces the colour formula when another Service is picked on a new Appointment', () => {
        renderDialog({ clientId: 1 });

        pick('Serviço', 'Coloração');
        fireEvent.change(field('Fórmula de cor'), { target: { value: 'typed by staff' } });
        pick('Serviço', 'Madeixas');

        expect(field('Fórmula de cor').value).toBe('6.1 + 20vol');
        expect(field('Preço (€)').value).toBe('85,00');
        expect(field('Duração (minutos)').value).toBe('120');
    });

    it('clears the colour formula when a Service that does not use one is picked on a new Appointment', () => {
        renderDialog({ clientId: 1 });

        pick('Serviço', 'Coloração');
        pick('Serviço', 'Corte');

        expect(queryField('Fórmula de cor')).toBeNull();
        expect(field('Preço (€)').value).toBe('25,00');
    });

    it('refills only the price and duration on an edit, and keeps the colour formula', () => {
        renderDialog({ appointment: { ...appointment, uses_colour_formula: true, colour_formula: 'stored formula' } });

        pick('Serviço', 'Madeixas');

        expect(field('Preço (€)').value).toBe('85,00');
        expect(field('Duração (minutos)').value).toBe('120');
        expect(field('Fórmula de cor').value).toBe('stored formula');
    });

    it('does not add a colour formula on an edit to a Service that uses one', () => {
        renderDialog({ appointment });

        pick('Serviço', 'Madeixas');

        expect(field('Fórmula de cor').value).toBe('');
        expect(field('Preço (€)').value).toBe('85,00');
    });
});

describe('AppointmentDialog duplicate check reset', () => {
    const matchesName = () => vi.mocked(postJson).mockResolvedValue({ name: true, phone: false });
    const sentRequests = () => vi.mocked(postJson).mock.calls.length;

    it('shows no Cliente já existente warning when "+ Novo cliente" is chosen again after an existing Client was picked', async () => {
        matchesName();
        renderDialog();

        pick('Cliente', 'Novo cliente');
        fireEvent.change(field('Nome do novo cliente'), { target: { value: 'Maria Silva' } });
        fireEvent.blur(field('Nome do novo cliente'));
        await screen.findByText('Cliente já existente');

        pick('Cliente', 'Joana Costa');
        pick('Cliente', 'Novo cliente');

        expect(screen.queryByText('Cliente já existente')).toBeNull();
    });

    it('does not check what a "+ Novo cliente" search filled in when staff leave the field unchanged', () => {
        matchesName();
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Maria Silva');
        fireEvent.blur(field('Nome do novo cliente'));

        expect(sentRequests()).toBe(0);
        expect(screen.queryByText('Cliente já existente')).toBeNull();
    });
});

describe('AppointmentDialog client pick', () => {
    it('clears the new-Client fields when an existing Client is picked', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana');
        expect(field('Nome do novo cliente').value).toBe('Ana');

        pick('Cliente', 'Joana Costa');

        expect(queryField('Nome do novo cliente')).toBeNull();
        expect(queryField('Telefone')).toBeNull();
        expect(screen.getByRole('combobox', { name: 'Cliente' }).textContent).toContain('Joana Costa');
    });

    it('shows the new-Client fields blank again after an existing Client was picked and "+ Novo cliente" is chosen with nothing typed', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana');
        pick('Cliente', 'Joana Costa');
        pick('Cliente', 'Novo cliente');

        expect(field('Nome do novo cliente').value).toBe('');
        expect(field('Telefone').value).toBe('');
    });

    it('leaves Nome blank when a phone search picks "+ Novo cliente" after a name search was cleared by an existing Client pick', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana Reis');
        pick('Cliente', 'Joana Costa');
        pick('Cliente', 'Novo cliente', '931 222 333');

        expect(field('Nome do novo cliente').value).toBe('');
        expect(field('Telefone').value).toBe('931 222 333');
    });

    it('leaves Telefone blank when "+ Novo cliente" is chosen with nothing typed after a phone search was cleared by an existing Client pick', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', '931 222 333');
        pick('Cliente', 'Joana Costa');
        pick('Cliente', 'Novo cliente');

        expect(field('Telefone').value).toBe('');
        expect(field('Nome do novo cliente').value).toBe('');
    });

    it('fills Nome with a name search', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana Reis');

        expect(field('Nome do novo cliente').value).toBe('Ana Reis');
        expect(field('Telefone').value).toBe('');
    });

    it('fills Telefone with a phone search', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', '931 222 333');

        expect(field('Telefone').value).toBe('931 222 333');
        expect(field('Nome do novo cliente').value).toBe('');
    });

    it('keeps what staff typed when the chosen "+ Novo cliente" row is picked again', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana Reis');
        fireEvent.change(field('Telefone'), { target: { value: '931222333' } });

        pick('Cliente', 'Novo cliente', 'Outro');

        expect(field('Nome do novo cliente').value).toBe('Ana Reis');
        expect(field('Telefone').value).toBe('931222333');
    });

    it('treats a search that mixes letters and digits as a name', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana 2');

        expect(field('Nome do novo cliente').value).toBe('Ana 2');
        expect(field('Telefone').value).toBe('');
    });

    it('changes nothing when a phone search re-picks the chosen "+ Novo cliente" row while Nome holds text', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana Reis');
        pick('Cliente', 'Novo cliente', '931 222 333');

        expect(field('Nome do novo cliente').value).toBe('Ana Reis');
        expect(field('Telefone').value).toBe('');
    });

    it('changes nothing when a name search re-picks the chosen "+ Novo cliente" row while Telefone holds text', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', '931 222 333');
        pick('Cliente', 'Novo cliente', 'Ana Reis');

        expect(field('Telefone').value).toBe('931 222 333');
        expect(field('Nome do novo cliente').value).toBe('');
    });

    it('fills from the search again when the chosen "+ Novo cliente" row is re-picked after staff blanked both fields', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', 'Ana Reis');
        fireEvent.change(field('Nome do novo cliente'), { target: { value: '' } });
        pick('Cliente', 'Novo cliente', '931 222 333');

        expect(field('Telefone').value).toBe('931 222 333');
        expect(field('Nome do novo cliente').value).toBe('');
    });

    it('does not refill the price, duration and colour formula when the chosen "+ Novo cliente" row is picked again', () => {
        renderDialog({ clientId: 1 });

        pick('Cliente', 'Novo cliente', 'Ana Reis');
        pick('Serviço', 'Coloração');
        fireEvent.change(field('Preço (€)'), { target: { value: '70,00' } });
        fireEvent.change(field('Fórmula de cor'), { target: { value: 'typed by staff' } });

        pick('Cliente', 'Novo cliente');

        expect(field('Preço (€)').value).toBe('70,00');
        expect(field('Fórmula de cor').value).toBe('typed by staff');
    });

    it('keeps a typed price and colour formula when the chosen "+ Novo cliente" row is picked again with blank fields on the empty client list', () => {
        renderDialog({ clients: [] });

        pick('Serviço', 'Coloração');
        fireEvent.change(field('Preço (€)'), { target: { value: '70,00' } });
        fireEvent.change(field('Fórmula de cor'), { target: { value: 'typed by staff' } });

        pick('Cliente', 'Novo cliente', 'Ana Reis');

        expect(field('Nome do novo cliente').value).toBe('Ana Reis');
        expect(field('Preço (€)').value).toBe('70,00');
        expect(field('Fórmula de cor').value).toBe('typed by staff');
    });

    it('fills nothing when the search is only spaces', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', '   ');

        expect(field('Nome do novo cliente').value).toBe('');
        expect(field('Telefone').value).toBe('');
    });

    it('takes the search without its surrounding spaces as the name', () => {
        renderDialog();

        pick('Cliente', 'Novo cliente', '  Ana Reis  ');

        expect(field('Nome do novo cliente').value).toBe('Ana Reis');
    });

    it('opens on an empty client list with "+ Novo cliente" chosen and its fields blank', () => {
        renderDialog({ clients: [] });

        expect(field('Nome do novo cliente').value).toBe('');
        expect(field('Telefone').value).toBe('');
    });

    it('fills Nome from a search on the empty client list, where the row opens already chosen', () => {
        renderDialog({ clients: [] });

        pick('Cliente', 'Novo cliente', 'Ana Reis');

        expect(field('Nome do novo cliente').value).toBe('Ana Reis');
    });
});

describe('AppointmentDialog Cliente highlight', () => {
    it('rests on "+ Novo cliente" when reopened after an existing Client was picked, so Enter keeps it', () => {
        renderDialog();

        pick('Cliente', 'Joana Costa');
        pick('Cliente', 'Novo cliente');

        fireEvent.click(screen.getByRole('combobox', { name: 'Cliente' }));

        expect(highlighted()).toBe('+ Novo cliente');

        fireEvent.keyDown(screen.getByPlaceholderText('Pesquisar cliente…'), { key: 'Enter' });

        expect(screen.getByRole('combobox', { name: 'Cliente' }).textContent).toContain('+ Novo cliente');
        expect(field('Nome do novo cliente').value).toBe('');
    });
});

describe('AppointmentDialog client history link', () => {
    it('makes the Client name and "Ver ficha do cliente" under it one link to the Client history in the edit dialog title', () => {
        renderDialog({ appointment });

        const link = screen.getByRole('link', { name: /Ver ficha do cliente/ });
        const title = screen.getByRole('heading', { name: 'Maria Silva' });
        const hint = screen.getByText('Ver ficha do cliente');

        expect(link.getAttribute('href')).toBe('/clients/1');
        expect(link.contains(title)).toBe(true);
        expect(link.contains(hint)).toBe(true);
        expect(title.compareDocumentPosition(hint) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        // The icon is decoration: the link is named by its text alone.
        expect(link.querySelector('svg')?.getAttribute('aria-hidden')).toBe('true');
    });

    it('puts only "+ Adicionar serviço" in the bottom-left slot of the edit dialog', () => {
        renderDialog({ appointment });

        const footer = screen.getByRole('button', { name: 'Guardar' }).parentElement?.parentElement as HTMLElement;

        expect(footer.firstElementChild?.childElementCount).toBe(1);
        expect(footer.firstElementChild?.contains(screen.getByRole('button', { name: '+ Adicionar serviço' }))).toBe(true);
    });

    it.each(['pending', 'confirmed', 'completed', 'cancelled', 'no_show'])('offers "+ Adicionar serviço" on a %s Appointment', (status) => {
        renderDialog({ appointment: { ...appointment, status } });

        expect(screen.getByRole('button', { name: '+ Adicionar serviço' })).toBeTruthy();
    });

    it('shows no Client link in the create dialog, which keeps "+ Adicionar serviço" bottom-left', () => {
        renderDialog();

        expect(screen.queryByRole('link', { name: /Ver ficha do cliente/ })).toBeNull();
        expect(screen.getByRole('button', { name: '+ Adicionar serviço' })).toBeTruthy();
    });
});

describe('AppointmentDialog next Appointment', () => {
    // Saving goes through the router, which the test answers as the server would: saved, with the flash it is given.
    const saveWithFlash = (flash: object) => {
        vi.spyOn(router, 'visit').mockImplementation(((_url: unknown, options: { onSuccess?: (page: unknown) => void }) => {
            options.onSuccess?.({ props: { flash } });
        }) as typeof router.visit);
    };
    const saveWithBooked = () => saveWithFlash({ booked: { client_id: 1, date: '2026-03-02', start_time: '10:45' } });

    afterEach(() => vi.restoreAllMocks());

    it('turns into the new-Appointment form for the same Client, with the Client fixed', () => {
        saveWithBooked();
        renderDialog({ appointment });

        fireEvent.click(screen.getByRole('button', { name: '+ Adicionar serviço' }));

        expect(screen.getByText('Marcar serviço')).toBeTruthy();
        expect(field('Hora de início').value).toBe('10:45');
        // The Client is shown by name, with no list to pick another one from and no "+ Novo cliente".
        expect(document.getElementById('client')?.textContent).toBe('Maria Silva');
        expect(screen.queryByRole('combobox', { name: 'Cliente' })).toBeNull();
        expect(screen.queryByText('+ Novo cliente')).toBeNull();
    });

    it('chains again from the new form, for the same Client, and keeps the dialog open', () => {
        const onClose = vi.fn();
        saveWithBooked();
        renderDialog({ appointment, onClose });
        fireEvent.click(screen.getByRole('button', { name: '+ Adicionar serviço' }));

        pick('Serviço', 'Corte');
        fireEvent.click(screen.getByRole('button', { name: '+ Adicionar serviço' }));

        // The next form is blank again, with the Client still fixed.
        expect(screen.getByText('Marcar serviço')).toBeTruthy();
        expect(document.getElementById('client')?.textContent).toBe('Maria Silva');
        expect(screen.getByRole('combobox', { name: 'Serviço' }).textContent).not.toContain('Corte');
        expect(onClose).not.toHaveBeenCalled();
    });

    it('closes the dialog when "Guardar" saves the new form', () => {
        const onClose = vi.fn();
        saveWithBooked();
        renderDialog({ appointment, onClose });
        fireEvent.click(screen.getByRole('button', { name: '+ Adicionar serviço' }));

        pick('Serviço', 'Corte');
        fireEvent.submit(document.getElementById('appointment-form') as HTMLFormElement);

        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('closes the dialog and opens no form when the server offers no next Appointment', () => {
        const onClose = vi.fn();
        // A chain that would end on a later day: the save succeeds with no booked information.
        saveWithFlash({});
        renderDialog({ appointment, onClose });

        fireEvent.click(screen.getByRole('button', { name: '+ Adicionar serviço' }));

        expect(onClose).toHaveBeenCalledTimes(1);
        expect(screen.queryByText('Marcar serviço')).toBeNull();
    });
});

describe('AppointmentDialog status', () => {
    const dialog = (item: AppointmentItem) => (
        <AppointmentDialog appointment={item} initial={initial} clients={clients} services={services} onClose={() => undefined} />
    );

    it('shows the status of the Appointment it is given, also when that changes while it is open', () => {
        const { rerender } = render(dialog(appointment));

        expect(screen.getByText('Estado: Confirmada')).toBeTruthy();

        rerender(dialog({ ...appointment, status: 'pending' }));

        expect(screen.getByText('Estado: Pendente')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Pendente' }).hasAttribute('disabled')).toBe(true);
        expect(screen.getByRole('button', { name: 'Confirmada' }).hasAttribute('disabled')).toBe(false);
    });
});
