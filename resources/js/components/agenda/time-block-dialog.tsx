import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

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

export default function TimeBlockDialog({
    block,
    initial,
    onClose,
}: {
    block: TimeBlockItem | null;
    initial: { date: string; time: string };
    onClose: () => void;
}) {
    const { data, setData, post, put, errors, processing } = useForm({
        all_day: block?.all_day ?? false,
        date: block?.start_date ?? initial.date,
        end_date: block?.end_date ?? initial.date,
        start_time: block && !block.all_day ? block.start_time : initial.time,
        end_time: block && !block.all_day ? block.end_time : '',
        reason: block?.reason ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (block) {
            put(`/agenda/bloqueios/${block.id}`, options);
        } else {
            post('/agenda/bloqueios', options);
        }
    };

    const remove = () => {
        if (block && window.confirm('Remover este bloqueio de horário?')) {
            router.delete(`/agenda/bloqueios/${block.id}`, { preserveScroll: true, onSuccess: onClose });
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{block ? 'Bloqueio de horário' : 'Novo bloqueio de horário'}</DialogTitle>
                    <DialogDescription>Períodos em que não está disponível para marcações.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={data.all_day} onChange={(e) => setData('all_day', e.target.checked)} />
                        Dia inteiro
                    </label>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1">
                            <Label htmlFor="block_date">{data.all_day ? 'Do dia' : 'Data'}</Label>
                            <Input id="block_date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} />
                            <InputError message={errors.date} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="block_end_date">{data.all_day ? 'Até ao dia' : 'Data de fim'}</Label>
                            <Input id="block_end_date" type="date" value={data.end_date} onChange={(e) => setData('end_date', e.target.value)} />
                            <InputError message={errors.end_date} />
                        </div>
                    </div>

                    {!data.all_day && (
                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="block_start">Início</Label>
                                <Input id="block_start" type="time" value={data.start_time} onChange={(e) => setData('start_time', e.target.value)} />
                                <InputError message={errors.start_time} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="block_end">Fim</Label>
                                <Input id="block_end" type="time" value={data.end_time} onChange={(e) => setData('end_time', e.target.value)} />
                                <InputError message={errors.end_time} />
                            </div>
                        </div>
                    )}

                    <div className="grid gap-1">
                        <Label htmlFor="block_reason">Motivo (opcional)</Label>
                        <Input id="block_reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} />
                        <InputError message={errors.reason} />
                    </div>

                    <div className="flex justify-between gap-2">
                        {block ? (
                            <Button type="button" variant="outline" onClick={remove}>
                                Remover
                            </Button>
                        ) : (
                            <span />
                        )}
                        <Button type="submit" disabled={processing}>
                            Guardar
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
