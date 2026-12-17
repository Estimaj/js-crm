import DialogShell from '@/components/appointments/dialog-shell';
import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { clock, DAY_END } from '@/lib/appointment-grid';
import { router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

// One Time block as drawn on a single day of the grid, plus what the form needs to edit the whole block.
export interface TimeBlockItem {
    id: number;
    date: string;
    start: number;
    duration_minutes: number;
    reason: string | null;
    all_day: boolean;
    start_date: string;
    start_time: string;
    end_date: string;
    end_time: string;
}

// A timed block ends by midnight: the end 24:00 is the midnight that closes its day.
const MIDNIGHT = clock(DAY_END);

export default function TimeBlockDialog({
    block,
    initial,
    onClose,
}: {
    block: TimeBlockItem | null;
    initial: { date: string; time: string };
    onClose: () => void;
}) {
    const { data, setData, transform, post, put, errors, processing } = useForm({
        all_day: block?.all_day ?? false,
        date: block?.start_date ?? initial.date,
        end_date: block?.end_date ?? initial.date,
        start_time: block && !block.all_day ? block.start_time : initial.time,
        end_time: block && !block.all_day ? block.end_time : '',
        reason: block?.reason ?? '',
    });

    // Até ao dia is only on screen for an all-day block, so a timed form carries a date nobody chose.
    // It counts as typed only once someone edited it, or when the block was already all day.
    const [endDateTyped, setEndDateTyped] = useState(block?.all_day ?? false);

    // A time input stops at 23:59, so a block that runs until midnight is ticked: its end is 24:00.
    const untilMidnight = data.end_time === MIDNIGHT;

    // Only an all-day block has an end date, so a timed block does not send one.
    transform(({ end_date, ...rest }) => (rest.all_day ? { ...rest, end_date } : rest));

    // An all-day block has no times, so ticking Dia inteiro drops a Fim that was typed before.
    // Até ao dia starts at Data, unless someone typed it: then it keeps that, unless it is before Data.
    const toggleAllDay = (allDay: boolean) =>
        setData((current) => ({
            ...current,
            all_day: allDay,
            end_date: allDay && !(endDateTyped && current.end_date >= current.date) ? current.date : current.end_date,
            end_time: allDay ? '' : current.end_time,
        }));

    const toggleUntilMidnight = (checked: boolean) => setData('end_time', checked ? MIDNIGHT : '');

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (block) {
            put(`/appointments/time-blocks/${block.id}`, options);
        } else {
            post('/appointments/time-blocks', options);
        }
    };

    const remove = () => {
        if (block && window.confirm('Remover este bloqueio de horário?')) {
            router.delete(`/appointments/time-blocks/${block.id}`, { preserveScroll: true, onSuccess: onClose });
        }
    };

    return (
        <DialogShell
            label={block ? 'Bloqueio de horário' : 'Novo bloqueio'}
            title="Bloquear horário"
            description="Períodos em que não está disponível para marcações."
            onClose={onClose}
            start={
                block && (
                    <Button type="button" variant="outline" onClick={remove}>
                        Remover
                    </Button>
                )
            }
            end={
                <>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button type="submit" form="time-block-form" disabled={processing}>
                        Guardar
                    </Button>
                </>
            }
        >
            <form id="time-block-form" onSubmit={submit} className="grid gap-4">
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={data.all_day} onChange={(e) => toggleAllDay(e.target.checked)} />
                    Dia inteiro
                </label>

                {data.all_day ? (
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="Do dia" htmlFor="block_date">
                            <Input id="block_date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} />
                            <InputError message={errors.date} />
                        </FormField>
                        <FormField label="Até ao dia" htmlFor="block_end_date">
                            <Input
                                id="block_end_date"
                                type="date"
                                value={data.end_date}
                                onChange={(e) => {
                                    setEndDateTyped(true);
                                    setData('end_date', e.target.value);
                                }}
                            />
                            <InputError message={errors.end_date} />
                        </FormField>
                    </div>
                ) : (
                    <>
                        <FormField label="Data" htmlFor="block_date">
                            <Input id="block_date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} />
                            <InputError message={errors.date} />
                        </FormField>
                        <div className="grid grid-cols-2 gap-3">
                            <FormField label="Início" htmlFor="block_start" className="content-start">
                                <Input id="block_start" type="time" value={data.start_time} onChange={(e) => setData('start_time', e.target.value)} />
                                <InputError message={errors.start_time} />
                            </FormField>
                            <FormField label="Fim" htmlFor="block_end" className="content-start">
                                <Input
                                    id="block_end"
                                    type="time"
                                    value={untilMidnight ? '' : data.end_time}
                                    disabled={untilMidnight}
                                    onChange={(e) => setData('end_time', e.target.value)}
                                />
                                <InputError message={errors.end_time} />
                                <label className="flex items-center gap-2 text-sm">
                                    <input type="checkbox" checked={untilMidnight} onChange={(e) => toggleUntilMidnight(e.target.checked)} />
                                    Até à meia-noite
                                </label>
                            </FormField>
                        </div>
                    </>
                )}

                <FormField label="Motivo (opcional)" htmlFor="block_reason">
                    <Input id="block_reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} />
                    <InputError message={errors.reason} />
                </FormField>
            </form>
        </DialogShell>
    );
}
