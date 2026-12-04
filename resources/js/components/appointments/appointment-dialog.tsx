import DialogShell from '@/components/appointments/dialog-shell';
import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

export interface ClientOption {
    id: number;
    name: string;
    phone: string | null;
    colour_formula: string | null;
}

export interface ServiceOption {
    id: number;
    name: string;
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

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs';
const NEW_CLIENT = 'new';

const STATUS_LABELS: Record<string, string> = {
    pending: 'Pendente',
    confirmed: 'Confirmada',
    completed: 'Realizada',
    cancelled: 'Cancelada',
    no_show: 'Faltou',
};

// Booking a new Appointment (`appointment` is null) or editing one. The Client of an existing Appointment is shown, not edited.
export default function AppointmentDialog({
    appointment,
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
    const { data, setData, post, put, errors, processing, reset, clearErrors } = useForm<FormValues>({
        client_id: initial.clientId ?? '',
        new_client_name: '',
        new_client_phone: '',
        service_id: appointment?.service_id ?? '',
        date: appointment?.date ?? initial.date,
        start_time: appointment?.time ?? initial.time,
        duration_minutes: appointment ? String(appointment.duration_minutes) : '',
        price: appointment?.price ?? '',
        colour_formula: appointment?.colour_formula ?? '',
        notes: appointment?.notes ?? '',
    });

    const [newClient, setNewClient] = useState(clients.length === 0);
    const service = services.find((s) => s.id === data.service_id);
    // An Appointment keeps its Service even after it is archived.
    const archivedService = appointment && !services.some((s) => s.id === appointment.service_id);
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
        setNewClient(value === NEW_CLIENT);

        if (value === NEW_CLIENT) {
            setData((current) => ({ ...current, client_id: '', ...startFor(current.service_id, '') }));
            return;
        }

        const clientId = value === '' ? '' : Number(value);
        setData((current) => ({
            ...current,
            client_id: clientId,
            new_client_name: '',
            new_client_phone: '',
            ...startFor(current.service_id, clientId),
        }));
    };

    const submit =
        (chain: boolean): FormEventHandler =>
        (e) => {
            e.preventDefault();

            if (appointment) {
                put(`/appointments/${appointment.id}`, { preserveScroll: true, onSuccess: onClose });
                return;
            }

            post('/appointments', {
                preserveScroll: true,
                onSuccess: (page) => {
                    const booked = (page.props as { flash?: { booked?: Booked } }).flash?.booked;

                    if (!chain || !booked) {
                        onClose();
                        return;
                    }

                    // Another Appointment for the same Client, starting when this one ends.
                    reset();
                    clearErrors();
                    setNewClient(false);
                    setData((current) => ({ ...current, client_id: booked.client_id, date: booked.date, start_time: booked.start_time }));
                },
            });
        };

    const statusLabel = appointment ? (STATUS_LABELS[appointment.status] ?? appointment.status) : '';

    return (
        <DialogShell
            label={appointment ? `Marcação · ${statusLabel}` : 'Nova marcação'}
            title={appointment ? appointment.client_name : 'Marcar serviço'}
            description={appointment ? `Estado: ${statusLabel}` : 'Fica confirmada ao guardar.'}
            showDescription={!appointment}
            onClose={onClose}
            start={
                appointment ? (
                    <Button asChild variant="ghost">
                        <Link href={`/clients/${appointment.client_id}`}>Abrir ficha →</Link>
                    </Button>
                ) : (
                    <Button type="button" variant="outline" disabled={processing} onClick={submit(true)}>
                        + Adicionar serviço
                    </Button>
                )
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
                {!appointment && (
                    <FormField label="Cliente" htmlFor="client" className="sm:col-span-2">
                        <select
                            id="client"
                            className={selectClass}
                            value={data.client_id === '' ? (newClient ? NEW_CLIENT : '') : data.client_id}
                            onChange={(e) => pickClient(e.target.value)}
                        >
                            <option value="">Escolher cliente</option>
                            <option value={NEW_CLIENT}>+ Novo cliente</option>
                            {clients.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                    {c.phone ? ` · ${c.phone}` : ''}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.client_id} />
                    </FormField>
                )}

                {!appointment && newClient && (
                    <>
                        <FormField label="Nome do novo cliente" htmlFor="new_client_name">
                            <Input id="new_client_name" value={data.new_client_name} onChange={(e) => setData('new_client_name', e.target.value)} />
                            <InputError message={errors.new_client_name} />
                        </FormField>
                        <FormField label="Telefone" htmlFor="new_client_phone">
                            <Input
                                id="new_client_phone"
                                value={data.new_client_phone}
                                onChange={(e) => setData('new_client_phone', e.target.value)}
                            />
                            <InputError message={errors.new_client_phone} />
                        </FormField>
                    </>
                )}

                <FormField label="Serviço" htmlFor="service" className="sm:col-span-2">
                    <select id="service" className={selectClass} value={data.service_id} onChange={(e) => pickService(e.target.value)} required>
                        <option value="" disabled>
                            Escolher serviço
                        </option>
                        {archivedService && <option value={appointment.service_id}>{appointment.service_name} (arquivado)</option>}
                        {services.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.service_id} />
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
