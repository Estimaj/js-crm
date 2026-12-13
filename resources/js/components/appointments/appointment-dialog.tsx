import ClientField from '@/components/appointments/client-field';
import DialogShell from '@/components/appointments/dialog-shell';
import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import SearchableSelect from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useDuplicateClientCheck } from '@/hooks/use-duplicate-client-check';
import { isPhoneSearch, type SelectOption } from '@/lib/option-search';
import { selectClass } from '@/lib/select-class';
import type { ClientOption } from '@/types';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

export interface ServiceOption {
    id: number;
    name: string;
    category_name: string;
    duration_minutes: number;
    price: string;
    uses_colour_formula: boolean;
}

export interface AppointmentItem {
    id: number;
    date: string;
    start: number;
    duration_minutes: number;
    lane: number;
    lanes: number;
    status: string;
    client_id: number;
    client_name: string;
    service_id: number;
    service_name: string;
    // The category the Appointment was booked with, which may differ from its Service's category now.
    service_category_name: string;
    time: string;
    price: string;
    price_label: string;
    uses_colour_formula: boolean;
    colour_formula: string | null;
    notes: string | null;
    payments: PaymentItem[];
    outstanding: string;
    outstanding_label: string;
    is_paid: boolean;
}

export interface PaymentItem {
    id: number;
    amount_label: string;
    method: string;
    received_on: string;
    recorded_by: string;
}

const METHOD_LABELS: Record<string, string> = {
    cash: 'Numerário',
    card: 'Cartão',
    bank_transfer: 'Transferência',
    other: 'Outro',
};

const today = () => new Date().toLocaleDateString('en-CA');

// Payments made towards an existing Appointment, what is still owed, and the form to record another.
function PaymentsSection({ appointment }: { appointment: AppointmentItem }) {
    const { data, setData, post, errors, processing, reset } = useForm({ amount: '', method: 'cash', received_on: today() });
    const [open, setOpen] = useState(false);

    const record: FormEventHandler = (e) => {
        e.preventDefault();
        post(`/appointments/${appointment.id}/payments`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOpen(false);
            },
        });
    };

    return (
        <section className="border-border space-y-2 border-t pt-4" aria-label="Pagamentos">
            <div className="flex items-center justify-between gap-2">
                <h3 className="text-muted-foreground text-xs font-bold tracking-[0.08em] uppercase">Pagamentos</h3>
                <span className="text-sm">Saldo em dívida: {appointment.outstanding_label}</span>
            </div>

            {appointment.payments.length === 0 ? (
                <p className="text-muted-foreground text-sm">Sem pagamentos registados.</p>
            ) : (
                <ul className="divide-y text-sm">
                    {appointment.payments.map((payment) => (
                        <li key={payment.id} className="flex items-center justify-between gap-2 py-1">
                            <span>
                                {payment.amount_label} · {METHOD_LABELS[payment.method] ?? payment.method} · {payment.received_on}
                                <span className="text-muted-foreground"> ({payment.recorded_by})</span>
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    if (window.confirm('Remover este pagamento?')) {
                                        router.delete(`/appointments/${appointment.id}/payments/${payment.id}`, { preserveScroll: true });
                                    }
                                }}
                            >
                                Remover
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            {!appointment.is_paid &&
                (open ? (
                    <form onSubmit={record} className="grid gap-3 sm:grid-cols-3">
                        <FormField label="Valor (€)" htmlFor="payment_amount">
                            <Input
                                id="payment_amount"
                                inputMode="decimal"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                placeholder={appointment.outstanding}
                            />
                            <InputError message={errors.amount} />
                        </FormField>
                        <FormField label="Método" htmlFor="payment_method">
                            <select
                                id="payment_method"
                                className={selectClass}
                                value={data.method}
                                onChange={(e) => setData('method', e.target.value)}
                            >
                                {Object.entries(METHOD_LABELS).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.method} />
                        </FormField>
                        <FormField label="Data" htmlFor="payment_received_on">
                            <Input
                                id="payment_received_on"
                                type="date"
                                max={today()}
                                value={data.received_on}
                                onChange={(e) => setData('received_on', e.target.value)}
                                required
                            />
                            <InputError message={errors.received_on} />
                        </FormField>
                        <div className="flex gap-2 sm:col-span-3">
                            <Button size="sm" disabled={processing}>
                                Guardar pagamento
                            </Button>
                            <Button type="button" size="sm" variant="ghost" onClick={() => setOpen(false)}>
                                Cancelar
                            </Button>
                        </div>
                    </form>
                ) : (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            setData('amount', appointment.outstanding);
                            setOpen(true);
                        }}
                    >
                        Registar pagamento
                    </Button>
                ))}
        </section>
    );
}

type Booked = { client_id: number; date: string; start_time: string };

type FormValues = {
    client_id: number | '';
    new_client_name: string;
    new_client_phone: string;
    service_id: number | '';
    date: string;
    start_time: string;
    duration_minutes: string;
    price: string;
    colour_formula: string;
    notes: string;
};

// A form with nothing filled in.
const blankValues: FormValues = {
    client_id: '',
    new_client_name: '',
    new_client_phone: '',
    service_id: '',
    date: '',
    start_time: '',
    duration_minutes: '',
    price: '',
    colour_formula: '',
    notes: '',
};

const STATUS_LABELS: Record<string, string> = {
    pending: 'Pendente',
    confirmed: 'Confirmada',
    completed: 'Realizada',
    cancelled: 'Cancelada',
    no_show: 'Faltou',
};

// Making a new Appointment (`opened` is null) or editing one. The Client of an existing Appointment is shown, not edited.
// "+ Adicionar serviço" saves the Appointment being edited and then turns the dialog into the new-Appointment form for the same Client.
export default function AppointmentDialog({
    appointment: opened,
    initial,
    clients,
    services,
    onClose,
}: {
    appointment: AppointmentItem | null;
    initial: { date: string; time: string; clientId?: number };
    clients: ClientOption[];
    services: ServiceOption[];
    onClose: () => void;
}) {
    // Set once "+ Adicionar serviço" has saved the edited Appointment and the dialog has turned into the next Appointment's form.
    const [chained, setChained] = useState(false);
    // The Appointment being edited, read from the prop so a status change shows at once, or null once the dialog is making a new one.
    const appointment = chained ? null : opened;
    // The Client of the Appointment just edited stays fixed on the next one.
    const fixedClientName = chained ? opened?.client_name : undefined;
    const { data, setData, post, put, errors, processing, clearErrors } = useForm<FormValues>({
        ...blankValues,
        client_id: initial.clientId ?? '',
        service_id: opened?.service_id ?? '',
        date: opened?.date ?? initial.date,
        start_time: opened?.time ?? initial.time,
        duration_minutes: opened ? String(opened.duration_minutes) : '',
        price: opened?.price ?? '',
        colour_formula: opened?.colour_formula ?? '',
        notes: opened?.notes ?? '',
    });

    const [newClient, setNewClient] = useState(clients.length === 0);
    // The new-Client fields warn when they match an active Client. Only ClientField renders them, and only while "+ Novo cliente" is chosen.
    const duplicates = useDuplicateClientCheck({
        values: { name: data.new_client_name, phone: data.new_client_phone },
        excludeClientId: null,
    });
    const service = services.find((s) => s.id === data.service_id);
    // An Appointment keeps its Service even after it is archived.
    const archivedService = appointment && !services.some((s) => s.id === appointment.service_id);
    // The Serviço options, in Service name order with no grouping. Each reads "Category · Service", which is also what the search matches.
    // An archived Service stays as the Appointment's own option, marked and labelled with the category it was booked with, at its place by name.
    const serviceOptions: SelectOption[] = services.map((s) => ({ value: String(s.id), label: `${s.category_name} · ${s.name}` }));
    if (appointment && archivedService) {
        const archivedOption = {
            value: String(appointment.service_id),
            label: `${appointment.service_category_name} · ${appointment.service_name} (arquivado)`,
        };
        const after = services.findIndex((s) => s.name.localeCompare(appointment.service_name, 'pt', { sensitivity: 'base' }) > 0);
        serviceOptions.splice(after === -1 ? serviceOptions.length : after, 0, archivedOption);
    }
    // A stored formula stays visible and editable even if the Service does not use one, so saving never drops it unseen.
    const usesColourFormula = (service?.uses_colour_formula ?? appointment?.uses_colour_formula ?? false) || data.colour_formula !== '';

    // The picked Service's current price and duration, which an Appointment copies when it is booked and when it is edited to that Service.
    const priceAndDurationFor = (serviceId: number | '') => {
        const picked = services.find((s) => s.id === serviceId);

        return picked ? { duration_minutes: String(picked.duration_minutes), price: picked.price } : {};
    };

    const startFor = (serviceId: number | '', clientId: number | '') => {
        const picked = services.find((s) => s.id === serviceId);
        const known = clients.find((c) => c.id === clientId);

        return {
            ...priceAndDurationFor(serviceId),
            // A Service that uses a Colour formula starts with the Client colour formula.
            colour_formula: picked?.uses_colour_formula ? (known?.colour_formula ?? '') : '',
        };
    };

    const pickService = (value: string) => {
        const serviceId = value === '' ? '' : Number(value);
        // An edit takes only the price and duration: the colour formula stays as the Appointment has it.
        setData((current) => ({
            ...current,
            service_id: serviceId,
            ...(appointment ? priceAndDurationFor(serviceId) : startFor(serviceId, current.client_id)),
        }));
    };

    const pickClient = (value: string) => {
        // A pick resolves the Cliente errors that an earlier save left, so the message does not stay under the field.
        clearErrors('client_id', 'new_client_name', 'new_client_phone');
        setNewClient(false);

        const clientId = value === '' ? '' : Number(value);
        setData((current) => ({
            ...current,
            client_id: clientId,
            new_client_name: '',
            new_client_phone: '',
            ...startFor(current.service_id, clientId),
        }));
        // Choosing an existing Client shows no warning and runs no check.
        duplicates.resetTo({ name: '', phone: '' });
    };

    // Picks "+ Novo cliente" with the Cliente search text: a name search fills Nome with the text searched for, and a phone search fills Telefone
    // with it and leaves Nome as Staff typed it. Nothing typed leaves both blank. The price, duration and colour formula refill only when the row
    // is newly chosen. While it is chosen, ClientField calls this again only when its fields are blank and the search has text (the empty list
    // opens with it chosen), so what Staff typed in the new-Client fields is otherwise kept.
    const pickNewClient = (typed: string) => {
        clearErrors('client_id', 'new_client_name', 'new_client_phone');
        setNewClient(true);
        // A phone search fills Telefone and leaves Nome as it is; any other search fills Nome.
        const filled = isPhoneSearch(typed) ? { name: data.new_client_name, phone: typed } : { name: typed, phone: data.new_client_phone };
        setData((current) => ({
            ...current,
            client_id: '',
            new_client_name: filled.name,
            new_client_phone: filled.phone,
            ...(newClient ? {} : startFor(current.service_id, '')),
        }));
        // What the search filled in is not a change Staff made, so it is checked only once Staff change a field and leave it.
        duplicates.resetTo(filled);
    };

    // Another Appointment for the same Client, starting when the saved one ends: the new-Appointment form with only the Client, date and start
    // time filled. After an edit, the dialog stops being the edit dialog.
    const startNextAppointment = (booked: Booked) => {
        clearErrors();
        setChained(true);
        setNewClient(false);
        duplicates.resetTo({ name: '', phone: '' });
        setData({ ...blankValues, client_id: booked.client_id, date: booked.date, start_time: booked.start_time });
    };

    // After a save: chaining continues with the next Appointment when the server offered one, anything else closes the dialog.
    const afterSave = (chain: boolean) => (page: { props: object }) => {
        const booked = (page.props as { flash?: { booked?: Booked } }).flash?.booked;

        if (!chain || !booked) {
            onClose();
            return;
        }

        startNextAppointment(booked);
    };

    const submit =
        (chain: boolean): FormEventHandler =>
        (e) => {
            e.preventDefault();

            if (appointment) {
                put(`/appointments/${appointment.id}`, { preserveScroll: true, onSuccess: afterSave(chain) });
                return;
            }

            post('/appointments', { preserveScroll: true, onSuccess: afterSave(chain) });
        };

    const statusLabel = appointment ? (STATUS_LABELS[appointment.status] ?? appointment.status) : '';

    return (
        <DialogShell
            label={appointment ? `Marcação · ${statusLabel}` : 'Nova marcação'}
            title={appointment ? appointment.client_name : 'Marcar serviço'}
            description={appointment ? `Estado: ${statusLabel}` : 'Fica confirmada ao guardar.'}
            showDescription={!appointment}
            onClose={onClose}
            titleAction={
                appointment && (
                    <TooltipProvider delayDuration={150}>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button asChild variant="ghost" size="icon" className="size-7 shrink-0">
                                    <Link href={`/clients/${appointment.client_id}`} aria-label="Abrir ficha">
                                        <ArrowRight aria-hidden />
                                    </Link>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Abrir ficha</TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                )
            }
            start={
                <Button type="button" variant="outline" disabled={processing} onClick={submit(true)}>
                    + Adicionar serviço
                </Button>
            }
            end={
                <>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button type="submit" form="appointment-form" disabled={processing}>
                        Guardar
                    </Button>
                </>
            }
        >
            {appointment && (
                <div className="flex flex-wrap gap-2" role="group" aria-label="Estado da marcação">
                    {Object.entries(STATUS_LABELS).map(([status, label]) => (
                        <Button
                            key={status}
                            type="button"
                            size="sm"
                            className="rounded-full"
                            variant={appointment.status === status ? 'default' : 'outline'}
                            disabled={processing || appointment.status === status}
                            onClick={() => router.post(`/appointments/${appointment.id}/status`, { status }, { preserveScroll: true })}
                        >
                            {label}
                        </Button>
                    ))}
                </div>
            )}

            <form id="appointment-form" onSubmit={submit(false)} className="grid gap-4 sm:grid-cols-2">
                {fixedClientName !== undefined && (
                    <FormField label="Cliente" className="sm:col-span-2">
                        <div id="client" className="border-input flex h-9 items-center rounded-md border bg-transparent px-3 text-sm">
                            {fixedClientName}
                        </div>
                    </FormField>
                )}
                {!appointment && fixedClientName === undefined && (
                    <ClientField
                        clients={clients}
                        clientId={data.client_id}
                        newClient={newClient}
                        newClientName={data.new_client_name}
                        newClientPhone={data.new_client_phone}
                        errors={errors}
                        duplicates={duplicates}
                        onPickClient={pickClient}
                        onPickNewClient={pickNewClient}
                        onNewClientName={(value) => {
                            setData('new_client_name', value);
                            // Typing resolves the error an earlier save left, so the warning can show again once the field is left.
                            clearErrors('new_client_name');
                        }}
                        onNewClientPhone={(value) => {
                            setData('new_client_phone', value);
                            clearErrors('new_client_phone');
                        }}
                    />
                )}

                <FormField label="Serviço" htmlFor="service" className="sm:col-span-2">
                    <SearchableSelect
                        id="service"
                        options={serviceOptions}
                        value={data.service_id === '' ? '' : String(data.service_id)}
                        onChange={pickService}
                        required
                        error={errors.service_id}
                        placeholder="Pesquisar serviço…"
                        emptyText="Nenhum serviço encontrado."
                        label="Serviço"
                    />
                </FormField>

                <FormField label="Data" htmlFor="date">
                    <Input id="date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} required />
                    <InputError message={errors.date} />
                </FormField>
                <FormField label="Hora de início" htmlFor="start_time">
                    <Input
                        id="start_time"
                        type="time"
                        min="05:00"
                        step={60}
                        value={data.start_time}
                        onChange={(e) => setData('start_time', e.target.value)}
                        required
                    />
                    <InputError message={errors.start_time} />
                </FormField>
                <FormField label="Duração (minutos)" htmlFor="duration_minutes">
                    <Input
                        id="duration_minutes"
                        inputMode="numeric"
                        value={data.duration_minutes}
                        onChange={(e) => setData('duration_minutes', e.target.value)}
                        placeholder={service ? String(service.duration_minutes) : ''}
                    />
                    <InputError message={errors.duration_minutes} />
                </FormField>
                <FormField label="Preço (€)" htmlFor="price">
                    <Input
                        id="price"
                        inputMode="decimal"
                        value={data.price}
                        onChange={(e) => setData('price', e.target.value)}
                        placeholder={service?.price ?? '0,00'}
                    />
                    <InputError message={errors.price} />
                </FormField>

                {usesColourFormula && (
                    <FormField label="Fórmula de cor" htmlFor="colour_formula" className="sm:col-span-2">
                        <textarea
                            id="colour_formula"
                            className="border-input min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs"
                            value={data.colour_formula}
                            onChange={(e) => setData('colour_formula', e.target.value)}
                        />
                        <InputError message={errors.colour_formula} />
                    </FormField>
                )}

                <FormField label="Notas" htmlFor="notes" className="sm:col-span-2">
                    <textarea
                        id="notes"
                        className="border-input min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                    <InputError message={errors.notes} />
                </FormField>
            </form>

            {appointment && <PaymentsSection appointment={appointment} />}
        </DialogShell>
    );
}
