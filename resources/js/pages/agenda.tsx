import AppointmentDialog, { AppointmentItem, ClientOption, ServiceOption } from '@/components/agenda/appointment-dialog';
import TimeBlockDialog, { TimeBlockItem } from '@/components/agenda/time-block-dialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Agenda', href: '/agenda' }];

const FIRST_HOUR = 5;
const LAST_HOUR = 24;
const PX_PER_MINUTE = 1.2;
const SLOT_SIZES = [15, 30, 60];
const SLOT_KEY = 'agenda.slot-minutes';

const hours = Array.from({ length: LAST_HOUR - FIRST_HOUR }, (_, i) => FIRST_HOUR + i);

// Pending has the stronger colour; Confirmed and Completed are lighter; closed ones are muted.
const STATUS_CLASSES: Record<string, string> = {
    pending: 'border-pink-700 bg-pink-500 text-white',
    confirmed: 'border-pink-300 bg-pink-100 text-pink-950',
    completed: 'border-emerald-300 bg-emerald-100 text-emerald-950',
    cancelled: 'border-neutral-300 bg-neutral-100 text-neutral-500 line-through',
    no_show: 'border-neutral-300 bg-neutral-100 text-neutral-500 line-through',
};

function readSlot(): number {
    try {
        const stored = Number(window.localStorage.getItem(SLOT_KEY));
        return SLOT_SIZES.includes(stored) ? stored : 30;
    } catch {
        return 30;
    }
}

function shiftDate(date: string, days: number): string {
    const shifted = new Date(`${date}T00:00:00Z`);
    shifted.setUTCDate(shifted.getUTCDate() + days);

    return shifted.toISOString().slice(0, 10);
}

function dayLabel(date: string): string {
    return new Intl.DateTimeFormat('pt-PT', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(
        new Date(`${date}T00:00:00Z`),
    );
}

function clock(minutes: number): string {
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

type Dialog =
    | { type: 'book'; date: string; time: string; clientId?: number }
    | { type: 'view'; id: number }
    | { type: 'block'; date: string; time: string }
    | { type: 'block-view'; id: number; date: string }
    | null;

export default function Agenda({
    view,
    date,
    today,
    days,
    appointments,
    time_blocks,
    clients,
    services,
    book_client,
    book_new,
}: {
    view: 'day' | 'week';
    date: string;
    today: string;
    days: string[];
    appointments: AppointmentItem[];
    time_blocks: TimeBlockItem[];
    clients: ClientOption[];
    services: ServiceOption[];
    book_client: number | null;
    book_new: boolean;
}) {
    const [slot, setSlot] = useState(readSlot);
    const [dialog, setDialog] = useState<Dialog>(
        // Coming from a Ficha's or the Dashboard's "Nova marcação": booking is already open (for that Client, if any).
        book_client === null && !book_new
            ? null
            : { type: 'book', date: view === 'day' ? date : today, time: '09:00', clientId: book_client ?? undefined },
    );

    const go = (params: { view?: string; date?: string }) =>
        router.get('/agenda', { view, date, ...params }, { preserveScroll: true, preserveState: true, replace: true });

    const chooseSlot = (minutes: number) => {
        setSlot(minutes);

        try {
            window.localStorage.setItem(SLOT_KEY, String(minutes));
        } catch {
            // Remembering the choice is a convenience only.
        }
    };

    const step = view === 'week' ? 7 : 1;
    const slotsPerDay = ((LAST_HOUR - FIRST_HOUR) * 60) / slot;
    const opened = dialog?.type === 'view' ? (appointments.find((a) => a.id === dialog.id) ?? null) : null;
    const openedBlock = dialog?.type === 'block-view' ? (time_blocks.find((b) => b.id === dialog.id && b.date === dialog.date) ?? null) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Agenda" />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Agenda</h1>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={() => setDialog({ type: 'block', date: view === 'day' ? date : today, time: '09:00' })}>
                            Novo bloqueio
                        </Button>
                        <Button onClick={() => setDialog({ type: 'book', date: view === 'day' ? date : today, time: '09:00' })}>Nova marcação</Button>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="outline" size="sm" onClick={() => go({ date: shiftDate(date, -step) })} aria-label="Anterior">
                        ←
                    </Button>
                    <Button variant="outline" size="sm" onClick={() => go({ date: today })}>
                        Hoje
                    </Button>
                    <Button variant="outline" size="sm" onClick={() => go({ date: shiftDate(date, step) })} aria-label="Seguinte">
                        →
                    </Button>

                    <div className="flex gap-1" role="group" aria-label="Vista">
                        {(['day', 'week'] as const).map((option) => (
                            <Button key={option} size="sm" variant={view === option ? 'default' : 'outline'} onClick={() => go({ view: option })}>
                                {option === 'day' ? 'Dia' : 'Semana'}
                            </Button>
                        ))}
                    </div>

                    <div className="flex gap-1" role="group" aria-label="Intervalo">
                        {SLOT_SIZES.map((minutes) => (
                            <Button key={minutes} size="sm" variant={slot === minutes ? 'default' : 'outline'} onClick={() => chooseSlot(minutes)}>
                                {minutes} min
                            </Button>
                        ))}
                    </div>
                </div>

                <div className="overflow-x-auto rounded-md border">
                    <div className="grid min-w-[640px]" style={{ gridTemplateColumns: `3.5rem repeat(${days.length}, minmax(0, 1fr))` }}>
                        <div className="bg-background sticky top-0 border-b" />
                        {days.map((day) => (
                            <div
                                key={day}
                                className={`border-b border-l p-2 text-center text-sm font-medium capitalize ${day === today ? 'bg-pink-50' : ''}`}
                            >
                                {dayLabel(day)}
                            </div>
                        ))}

                        <div className="relative" style={{ height: (LAST_HOUR - FIRST_HOUR) * 60 * PX_PER_MINUTE }}>
                            {hours.map((hour) => (
                                <div
                                    key={hour}
                                    className="absolute right-1 -translate-y-2 text-xs text-neutral-500"
                                    style={{ top: (hour - FIRST_HOUR) * 60 * PX_PER_MINUTE }}
                                >
                                    {hour === FIRST_HOUR ? '' : clock(hour * 60)}
                                </div>
                            ))}
                        </div>

                        {days.map((day) => (
                            <div key={day} className="relative border-l" style={{ height: (LAST_HOUR - FIRST_HOUR) * 60 * PX_PER_MINUTE }}>
                                {Array.from({ length: slotsPerDay }, (_, index) => {
                                    const minutes = FIRST_HOUR * 60 + index * slot;

                                    return (
                                        <button
                                            key={minutes}
                                            type="button"
                                            aria-label={`Marcar ${dayLabel(day)} às ${clock(minutes)}`}
                                            className={`block w-full border-t hover:bg-neutral-100 ${minutes % 60 === 0 ? 'border-neutral-300' : 'border-neutral-100'}`}
                                            style={{ height: slot * PX_PER_MINUTE }}
                                            onClick={() => setDialog({ type: 'book', date: day, time: clock(minutes) })}
                                        />
                                    );
                                })}

                                {time_blocks
                                    .filter((block) => block.date === day)
                                    .map((block) => (
                                        <button
                                            key={`${block.id}-${block.date}`}
                                            type="button"
                                            aria-label={`Bloqueio de horário${block.reason ? `: ${block.reason}` : ''}`}
                                            onClick={() => setDialog({ type: 'block-view', id: block.id, date: block.date })}
                                            className="absolute inset-x-0 overflow-hidden border-y border-dashed border-neutral-400 bg-neutral-200/90 [background-image:repeating-linear-gradient(135deg,transparent_0_6px,rgba(0,0,0,0.07)_6px_12px)] px-1 py-0.5 text-left text-xs text-neutral-700"
                                            style={{
                                                top: Math.max(0, block.start - FIRST_HOUR * 60) * PX_PER_MINUTE,
                                                height:
                                                    Math.max(0, block.duration_minutes - Math.max(0, FIRST_HOUR * 60 - block.start)) * PX_PER_MINUTE,
                                            }}
                                        >
                                            <span className="block font-medium">
                                                {block.all_day
                                                    ? 'Dia inteiro'
                                                    : `${clock(block.start)}–${clock(block.start + block.duration_minutes)}`}
                                            </span>
                                            {block.reason && <span className="block">{block.reason}</span>}
                                        </button>
                                    ))}

                                {appointments
                                    .filter((appointment) => appointment.date === day)
                                    .map((appointment) => (
                                        <button
                                            key={appointment.id}
                                            type="button"
                                            onClick={() => setDialog({ type: 'view', id: appointment.id })}
                                            className={`absolute overflow-hidden rounded border-l-4 px-1 py-0.5 text-left text-xs shadow-sm ${STATUS_CLASSES[appointment.status] ?? ''}`}
                                            style={{
                                                top: (appointment.start - FIRST_HOUR * 60) * PX_PER_MINUTE,
                                                height: appointment.duration_minutes * PX_PER_MINUTE,
                                                left: `${(appointment.lane / appointment.lanes) * 100}%`,
                                                width: `${100 / appointment.lanes}%`,
                                            }}
                                        >
                                            <span className="block font-medium">{appointment.client_name}</span>
                                            <span className="block">
                                                {appointment.time} · {appointment.service_name}
                                            </span>
                                        </button>
                                    ))}
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {dialog?.type === 'book' && (
                <AppointmentDialog
                    key={`${dialog.date}-${dialog.time}`}
                    appointment={null}
                    initial={{ date: dialog.date, time: dialog.time, clientId: dialog.clientId }}
                    clients={clients}
                    services={services}
                    onClose={() => setDialog(null)}
                />
            )}

            {dialog?.type === 'block' && (
                <TimeBlockDialog
                    key={`block-${dialog.date}-${dialog.time}`}
                    block={null}
                    initial={{ date: dialog.date, time: dialog.time }}
                    onClose={() => setDialog(null)}
                />
            )}

            {openedBlock && (
                <TimeBlockDialog
                    key={`block-${openedBlock.id}`}
                    block={openedBlock}
                    initial={{ date: openedBlock.start_date, time: openedBlock.start_time }}
                    onClose={() => setDialog(null)}
                />
            )}

            {opened && (
                <AppointmentDialog
                    key={opened.id}
                    appointment={opened}
                    initial={{ date: opened.date, time: opened.time }}
                    clients={clients}
                    services={services}
                    onClose={() => setDialog(null)}
                />
            )}
        </AppLayout>
    );
}
