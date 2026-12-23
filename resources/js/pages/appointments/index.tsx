import AppointmentDialog, { AppointmentItem, ServiceOption } from '@/components/appointments/appointment-dialog';
import TimeBlockDialog, { TimeBlockItem } from '@/components/appointments/time-block-dialog';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import {
    appointmentBox,
    blockBox,
    blockRange,
    clock,
    duration,
    gridHours,
    gridMinutes,
    gridSlots,
    PX_PER_MINUTE,
    readSlot,
    shiftDate,
    SLOT_KEY,
    SLOT_SIZES,
} from '@/lib/appointment-grid';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type ClientOption } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Agenda', href: '/appointments' }];

// v0's calendar-event colours: cream cards with a coloured left edge. Text is darkened where v0's own falls below AA contrast.
const STATUS_CLASSES: Record<string, string> = {
    pending: 'border-[#b7842a] bg-[#f3dfb0] text-[#5c3f12] shadow-[inset_0_0_0_1px_#dcae5e]',
    confirmed: 'border-[#a08268] bg-[#f4eee8] text-[#72573f]',
    completed: 'border-[#899b7f] bg-[#eff3eb] text-[#4f6b4e]',
    cancelled: 'border-[#8f857c] bg-[#e8e3de] text-[#5f564f] shadow-[inset_0_0_0_1px_#b3aaa2] line-through',
    no_show: 'border-[#8f857c] bg-[#e8e3de] text-[#5f564f] shadow-[inset_0_0_0_1px_#b3aaa2] line-through',
};

const STATUS_LABELS: Record<string, string> = {
    pending: 'Pendente',
    confirmed: 'Confirmada',
    completed: 'Realizada',
    cancelled: 'Cancelada',
    no_show: 'Faltou',
};

const LEGEND = [
    { label: 'Pendente', dot: 'bg-[#b7842a]' },
    { label: 'Confirmada', dot: 'bg-[#a08268]' },
    { label: 'Realizada', dot: 'bg-[#899b7f]' },
    { label: 'Cancelada / Faltou', dot: 'bg-[#b3aaa2]' },
];

const STRIPES = '[background-image:repeating-linear-gradient(135deg,#f6f3f0_0_6px,#ebe6e0_6px_12px)]';

function longDate(date: string): string {
    const text = new Intl.DateTimeFormat('pt-PT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
        new Date(`${date}T00:00:00Z`),
    );

    return text.charAt(0).toUpperCase() + text.slice(1);
}

// "16 — 22 nov. 2026", or with both months (and years) when the week spans them.
function weekRange(first: string, last: string): string {
    const part = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat('pt-PT', { ...options, timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`));
    const [firstYear, firstMonth] = first.split('-');
    const [lastYear, lastMonth] = last.split('-');

    if (firstYear !== lastYear) {
        return `${part(first, { day: 'numeric', month: 'short', year: 'numeric' })} — ${part(last, { day: 'numeric', month: 'short', year: 'numeric' })}`;
    }

    if (firstMonth !== lastMonth) {
        return `${part(first, { day: 'numeric', month: 'short' })} — ${part(last, { day: 'numeric', month: 'short', year: 'numeric' })}`;
    }

    return `${part(first, { day: 'numeric' })} — ${part(last, { day: 'numeric', month: 'short', year: 'numeric' })}`;
}

const segment = (active: boolean) =>
    `rounded-md px-3 py-1.5 text-xs font-semibold transition-colors ${active ? 'bg-[#eee8e2] text-[#644d3d]' : 'text-muted-foreground hover:bg-[#f7f4f0]'}`;

function dayLabel(date: string): string {
    return new Intl.DateTimeFormat('pt-PT', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(
        new Date(`${date}T00:00:00Z`),
    );
}

type Dialog =
    | { type: 'book'; date: string; time: string; clientId?: number }
    | { type: 'view'; id: number }
    | { type: 'block'; date: string; time: string }
    | { type: 'block-view'; id: number; date: string }
    | null;

export default function Appointments({
    view,
    date,
    today,
    days,
    appointments,
    grid_start,
    default_start_time,
    grey_ranges,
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
    /** Minutes since midnight where the grid starts: the earlier of morning opening and the earliest counted item. It ends at midnight. */
    grid_start: number;
    /** HH:MM a new Appointment starts at: morning opening. */
    default_start_time: string;
    /** Minutes since midnight outside Client hours, per shown day. */
    grey_ranges: Record<string, { start: number; end: number }[]>;
    time_blocks: TimeBlockItem[];
    clients: ClientOption[];
    services: ServiceOption[];
    book_client: number | null;
    book_new: boolean;
}) {
    const [slot, setSlot] = useState(() => readSlot(() => window.localStorage.getItem(SLOT_KEY)));
    const [dialog, setDialog] = useState<Dialog>(
        // Coming from a client history's or the Dashboard's "Nova marcação": booking is already open (for that Client, if any).
        book_client === null && !book_new
            ? null
            : { type: 'book', date: view === 'day' ? date : today, time: default_start_time, clientId: book_client ?? undefined },
    );

    const go = (params: { view?: string; date?: string }) =>
        router.get('/appointments', { view, date, ...params }, { preserveScroll: true, preserveState: true, replace: true });

    const chooseSlot = (minutes: number) => {
        setSlot(minutes);

        try {
            window.localStorage.setItem(SLOT_KEY, String(minutes));
        } catch {
            // Remembering the choice is a convenience only.
        }
    };

    const step = view === 'week' ? 7 : 1;
    const slots = gridSlots(grid_start, slot);
    const found = dialog?.type === 'view' ? (appointments.find((a) => a.id === dialog.id) ?? null) : null;
    // Saving can move the Appointment to a date outside the grid being shown, so the page stops listing it. "+ Adicionar serviço" still has to
    // open the next Appointment's form from that save, so the dialog keeps the Appointment it last saw until it closes.
    const lastOpened = useRef<AppointmentItem | null>(null);

    if (found) {
        lastOpened.current = found;
    }

    const opened = dialog?.type === 'view' ? (found ?? (lastOpened.current?.id === dialog.id ? lastOpened.current : null)) : null;
    const openedBlock = dialog?.type === 'block-view' ? (time_blocks.find((b) => b.id === dialog.id && b.date === dialog.date) ?? null) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Agenda" />

            <div>
                <PageHeader label="Marcações e disponibilidade" title="Agenda" subtitle={longDate(date)}>
                    <Button onClick={() => setDialog({ type: 'book', date: view === 'day' ? date : today, time: default_start_time })}>
                        <Plus /> Nova marcação
                    </Button>
                </PageHeader>

                <div className="mb-4 flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="icon" onClick={() => go({ date: shiftDate(date, -step) })} aria-label="Anterior">
                            <ChevronLeft />
                        </Button>
                        <Button variant="outline" onClick={() => go({ date: today })}>
                            Hoje
                        </Button>
                        <Button variant="outline" size="icon" onClick={() => go({ date: shiftDate(date, step) })} aria-label="Seguinte">
                            <ChevronRight />
                        </Button>
                        <span className="ml-2 text-sm font-semibold">
                            {view === 'week' ? weekRange(days[0], days[days.length - 1]) : longDate(date)}
                        </span>
                    </div>

                    <div className="flex flex-col items-end gap-2">
                        <div className="bg-card flex gap-1 rounded-lg border p-1" role="group" aria-label="Vista">
                            {(['day', 'week'] as const).map((option) => (
                                <button
                                    key={option}
                                    type="button"
                                    aria-pressed={view === option}
                                    className={segment(view === option)}
                                    onClick={() => go({ view: option })}
                                >
                                    {option === 'day' ? 'Dia' : 'Semana'}
                                </button>
                            ))}
                        </div>

                        <div className="flex gap-1" role="group" aria-label="Intervalo">
                            {SLOT_SIZES.map((minutes) => (
                                <button
                                    key={minutes}
                                    type="button"
                                    aria-pressed={slot === minutes}
                                    className={segment(slot === minutes)}
                                    onClick={() => chooseSlot(minutes)}
                                >
                                    {minutes === 60 ? '1 h' : `${minutes} min`}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Semana keeps its 640 px minimum and scrolls sideways on a phone. Dia drops it below 768 px, so the day fits the window. */}
                <div
                    data-testid="appointments-grid"
                    className="bg-card overflow-x-auto rounded-xl border border-[#ece7e1] shadow-[0_2px_6px_rgba(55,35,21,0.02)]"
                >
                    <div
                        className={cn('grid', view === 'week' ? 'min-w-[640px]' : 'md:min-w-[640px]')}
                        style={{ gridTemplateColumns: `3.5rem repeat(${days.length}, minmax(0, 1fr))` }}
                    >
                        <div className="border-b" />
                        {days.map((day) => (
                            <div
                                key={day}
                                className={`border-b border-l p-2 text-center text-sm font-medium capitalize ${day === today ? 'border-b-primary bg-mocha-soft text-primary border-b-2 font-bold' : ''}`}
                            >
                                {dayLabel(day)}
                            </div>
                        ))}

                        <div className="relative" style={{ height: gridMinutes(grid_start) * PX_PER_MINUTE }}>
                            {gridHours(grid_start).map((hour) => (
                                <div
                                    key={hour}
                                    className="text-muted-foreground absolute right-1 -translate-y-2 text-xs"
                                    style={{ top: (hour * 60 - grid_start) * PX_PER_MINUTE }}
                                >
                                    {clock(hour * 60)}
                                </div>
                            ))}
                        </div>

                        {days.map((day) => (
                            <div key={day} className="relative overflow-hidden border-l" style={{ height: gridMinutes(grid_start) * PX_PER_MINUTE }}>
                                {slots.map(({ start, minutes }) => (
                                    <button
                                        key={start}
                                        type="button"
                                        aria-label={`Marcar ${dayLabel(day)} às ${clock(start)}`}
                                        className={`focus-visible:outline-primary block w-full border-t -outline-offset-2 hover:bg-[#f7f4f0] ${start % 60 === 0 ? 'border-[#e3ddd6]' : 'border-[#f1ede8]'}`}
                                        style={{ height: minutes * PX_PER_MINUTE }}
                                        onClick={() => setDialog({ type: 'book', date: day, time: clock(start) })}
                                    />
                                ))}

                                {/* Time outside Client hours: a cue only, drawn under the Appointments and Time blocks and never in the way of a click. */}
                                {(grey_ranges[day] ?? []).map((range) => (
                                    <div
                                        key={`grey-${range.start}`}
                                        data-testid="grey-time"
                                        aria-hidden="true"
                                        className="pointer-events-none absolute inset-x-0 bg-black/[0.03]"
                                        style={blockBox(range.start, range.end - range.start, grid_start)}
                                    />
                                ))}

                                {time_blocks
                                    .filter((block) => block.date === day)
                                    .map((block) => (
                                        <button
                                            key={`${block.id}-${block.date}`}
                                            type="button"
                                            aria-label={`Bloqueio de horário${block.reason ? `: ${block.reason}` : ''}`}
                                            onClick={() => setDialog({ type: 'block-view', id: block.id, date: block.date })}
                                            className={`focus-visible:outline-primary absolute inset-x-0 overflow-hidden border-l-2 border-[#a79a8e] px-1.5 py-1 text-left text-xs text-[#5f5349] -outline-offset-2 ${STRIPES}`}
                                            style={blockBox(block.start, block.duration_minutes, grid_start)}
                                        >
                                            <span className={cn('block font-medium', view === 'day' && 'max-md:truncate')}>
                                                {block.all_day ? 'Dia inteiro' : blockRange(block.start, block.duration_minutes)}
                                            </span>
                                            {block.reason && <span className={cn('block', view === 'day' && 'max-md:truncate')}>{block.reason}</span>}
                                        </button>
                                    ))}

                                {appointments
                                    .filter((appointment) => appointment.date === day)
                                    .map((appointment) => (
                                        <button
                                            key={appointment.id}
                                            type="button"
                                            onClick={() => setDialog({ type: 'view', id: appointment.id })}
                                            className={`focus-visible:outline-primary absolute overflow-hidden rounded-[4px] border-l-[3px] px-1.5 py-1 text-left text-xs leading-snug -outline-offset-2 ${STATUS_CLASSES[appointment.status] ?? ''}`}
                                            style={{
                                                ...appointmentBox(appointment.start, appointment.duration_minutes, grid_start),
                                                left: `${(appointment.lane / appointment.lanes) * 100}%`,
                                                width: `${100 / appointment.lanes}%`,
                                            }}
                                        >
                                            <span className="block truncate font-bold">
                                                {appointment.time} · {appointment.client_name}
                                            </span>
                                            <span className="block truncate">{appointment.service_name}</span>
                                            <span className="block truncate">
                                                {STATUS_LABELS[appointment.status] ?? appointment.status} · {duration(appointment.duration_minutes)}
                                            </span>
                                        </button>
                                    ))}
                            </div>
                        ))}
                    </div>
                </div>

                <div className="text-muted-foreground mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                    {LEGEND.map((item) => (
                        <span key={item.label} className="flex items-center gap-1.5">
                            <span className={`size-2 rounded-full ${item.dot}`} />
                            {item.label}
                        </span>
                    ))}
                    <span className="flex items-center gap-1.5">
                        <span className={`size-2 rounded-full border border-[#a79a8e] ${STRIPES}`} />
                        Bloqueio
                    </span>
                    <Button
                        variant="outline"
                        className="ml-auto"
                        onClick={() => setDialog({ type: 'block', date: view === 'day' ? date : today, time: default_start_time })}
                    >
                        Bloquear horário
                    </Button>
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
