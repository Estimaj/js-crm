import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
        post(`/agenda/${appointment.id}/pagamentos`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOpen(false);
            },
        });
    };

    return (
        <section className="space-y-2 rounded-md border p-3" aria-label="Pagamentos">
            <div className="flex items-center justify-between gap-2">
                <h3 className="text-sm font-medium">Pagamentos</h3>
                {appointment.is_paid ? (
                    <span className="rounded bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-900">Paga</span>
                ) : (
                    <span className="text-sm">Em dívida: {appointment.outstanding_label}</span>
                )}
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
                                        router.delete(`/agenda/${appointment.id}/pagamentos/${payment.id}`, { preserveScroll: true });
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
                        <div className="grid gap-1">
                            <Label htmlFor="payment_amount">Valor (€)</Label>
                            <Input
                                id="payment_amount"
                                inputMode="decimal"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                placeholder={appointment.outstanding}
                            />
                            <InputError message={errors.amount} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="payment_method">Método</Label>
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
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="payment_received_on">Data</Label>
                            <Input
                                id="payment_received_on"
                                type="date"
                                max={today()}
                                value={data.received_on}
                                onChange={(e) => setData('received_on', e.target.value)}
                                required
                            />
                            <InputError message={errors.received_on} />
                        </div>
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
                        variant="secondary"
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

    const startFor = (serviceId: number | '', clientId: number | '') => {
        const picked = services.find((s) => s.id === serviceId);
        const known = clients.find((c) => c.id === clientId);

        return {
            ...(picked ? { duration_minutes: String(picked.duration_minutes), price: picked.price } : {}),
            // A Service that uses a Colour formula starts with the Client colour formula.
            colour_formula: picked?.uses_colour_formula ? (known?.colour_formula ?? '') : '',
        };
    };

    const pickService = (value: string) => {
        const serviceId = value === '' ? '' : Number(value);
        setData((current) => ({ ...current, service_id: serviceId, ...(appointment ? {} : startFor(serviceId, current.client_id)) }));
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
                put(`/agenda/${appointment.id}`, { preserveScroll: true, onSuccess: onClose });
                return;
            }

            post('/agenda', {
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

    const title = appointment ? 'Marcação' : 'Nova marcação';

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {appointment ? `Estado: ${STATUS_LABELS[appointment.status] ?? appointment.status}` : 'Fica pendente até ser confirmada.'}
                    </DialogDescription>
                </DialogHeader>

                {appointment && (
                    <div className="flex flex-wrap gap-2" role="group" aria-label="Estado da marcação">
                        {Object.entries(STATUS_LABELS).map(([status, label]) => (
                            <Button
                                key={status}
                                type="button"
                                size="sm"
                                variant={appointment.status === status ? 'default' : 'outline'}
                                disabled={processing || appointment.status === status}
                                onClick={() => router.post(`/agenda/${appointment.id}/estado`, { status }, { preserveScroll: true })}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
                )}

                {appointment && <PaymentsSection appointment={appointment} />}

                <form onSubmit={submit(false)} className="space-y-4">
                    {appointment ? (
                        <div className="grid gap-1">
                            <Label>Cliente</Label>
                            <Link href={`/clientes/${appointment.client_id}/edit`} className="text-sm font-medium underline">
                                {appointment.client_name}
                            </Link>
                        </div>
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="client">Cliente</Label>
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
                        </div>
                    )}

                    {!appointment && newClient && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="new_client_name">Nome do novo cliente</Label>
                                <Input
                                    id="new_client_name"
                                    value={data.new_client_name}
                                    onChange={(e) => setData('new_client_name', e.target.value)}
                                />
                                <InputError message={errors.new_client_name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="new_client_phone">Telefone</Label>
                                <Input
                                    id="new_client_phone"
                                    value={data.new_client_phone}
                                    onChange={(e) => setData('new_client_phone', e.target.value)}
                                />
                                <InputError message={errors.new_client_phone} />
                            </div>
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="service">Serviço</Label>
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
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="date">Data</Label>
                            <Input id="date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} required />
                            <InputError message={errors.date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="start_time">Hora de início</Label>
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
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="duration_minutes">Duração (minutos)</Label>
                            <Input
                                id="duration_minutes"
                                inputMode="numeric"
                                value={data.duration_minutes}
                                onChange={(e) => setData('duration_minutes', e.target.value)}
                                placeholder={service ? String(service.duration_minutes) : ''}
                            />
                            <InputError message={errors.duration_minutes} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="price">Preço (€)</Label>
                            <Input
                                id="price"
                                inputMode="decimal"
                                value={data.price}
                                onChange={(e) => setData('price', e.target.value)}
                                placeholder={service?.price ?? '0,00'}
                            />
                            <InputError message={errors.price} />
                        </div>
                    </div>

                    {usesColourFormula && (
                        <div className="grid gap-2">
                            <Label htmlFor="colour_formula">Fórmula de cor</Label>
                            <textarea
                                id="colour_formula"
                                className="border-input min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs"
                                value={data.colour_formula}
                                onChange={(e) => setData('colour_formula', e.target.value)}
                            />
                            <InputError message={errors.colour_formula} />
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="notes">Notas</Label>
                        <textarea
                            id="notes"
                            className="border-input min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                        />
                        <InputError message={errors.notes} />
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button disabled={processing}>Guardar</Button>
                        {!appointment && (
                            <Button type="button" variant="secondary" disabled={processing} onClick={submit(true)}>
                                + Adicionar serviço
                            </Button>
                        )}
                        <Button type="button" variant="ghost" onClick={onClose}>
                            Cancelar
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
