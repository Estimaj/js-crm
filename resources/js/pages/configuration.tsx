import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Panel } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Definições',
        href: '/configuration',
    },
];

/** The salon's Client hours as the page gets them: "HH:MM" times and the ISO numbers (Monday 1 to Sunday 7) of the operating days. */
type ClientHours = {
    opening_time: string;
    lunch_start: string;
    lunch_end: string;
    closing_time: string;
    operating_days: number[];
};

const weekdays = [
    { iso: 1, label: 'Segunda-feira' },
    { iso: 2, label: 'Terça-feira' },
    { iso: 3, label: 'Quarta-feira' },
    { iso: 4, label: 'Quinta-feira' },
    { iso: 5, label: 'Sexta-feira' },
    { iso: 6, label: 'Sábado' },
    { iso: 7, label: 'Domingo' },
];

const times = [
    { name: 'opening_time', label: 'Abertura da manhã' },
    { name: 'lunch_start', label: 'Início do almoço' },
    { name: 'lunch_end', label: 'Fim do almoço' },
    { name: 'closing_time', label: 'Hora de fecho' },
] as const;

function Saved({ show }: { show: boolean }) {
    return (
        <Transition show={show} enter="transition ease-in-out" enterFrom="opacity-0" leave="transition ease-in-out" leaveTo="opacity-0">
            <p className="text-muted-foreground text-sm">Guardado</p>
        </Transition>
    );
}

export default function Configuration({ hourly_rate, client_hours }: { hourly_rate: string; client_hours: ClientHours }) {
    const rate = useForm({ hourly_rate });
    const hours = useForm<ClientHours>(client_hours);

    const submitRate: FormEventHandler = (e) => {
        e.preventDefault();

        rate.put('/configuration', { preserveScroll: true });
    };

    const submitHours: FormEventHandler = (e) => {
        e.preventDefault();

        hours.put('/configuration/client-hours', { preserveScroll: true });
    };

    const toggleDay = (iso: number, open: boolean) => {
        hours.setData(
            'operating_days',
            open ? [...hours.data.operating_days, iso].sort((a, b) => a - b) : hours.data.operating_days.filter((d) => d !== iso),
        );
        hours.clearErrors('operating_days');
    };

    const daysError = hours.errors.operating_days ?? Object.entries(hours.errors).find(([key]) => key.startsWith('operating_days.'))?.[1];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Definições" />

            <PageHeader label="Preferências do salão" title="Definições" subtitle="Personalize o funcionamento do seu espaço." />

            <div className="grid max-w-xl gap-4">
                <form id="configuration-form" onSubmit={submitRate}>
                    <Panel
                        title="Custos"
                        subtitle="O custo de mão de obra do salão por hora, usado no custo dos serviços e copiado para cada nova marcação."
                    >
                        <FormField label="Custo por hora (€)" htmlFor="hourly_rate">
                            <Input
                                id="hourly_rate"
                                inputMode="decimal"
                                value={rate.data.hourly_rate}
                                onChange={(e) => rate.setData('hourly_rate', e.target.value)}
                                required
                                placeholder="0,00"
                            />
                            <InputError message={rate.errors.hourly_rate} />
                        </FormField>
                        <div className="mt-4 flex items-center justify-end gap-3">
                            <Saved show={rate.recentlySuccessful} />
                            <Button type="submit" disabled={rate.processing}>
                                Guardar alterações
                            </Button>
                        </div>
                    </Panel>
                </form>

                <form id="client-hours-form" onSubmit={submitHours}>
                    <Panel
                        title="Horário de atendimento"
                        subtitle="As horas e os dias em que o salão atende clientes. O mesmo horário vale para todos os dias de atendimento."
                    >
                        <div className="grid grid-cols-2 items-start gap-3">
                            {times.map(({ name, label }) => (
                                <FormField key={name} label={label} htmlFor={name}>
                                    <Input
                                        id={name}
                                        type="time"
                                        value={hours.data[name]}
                                        onChange={(e) => {
                                            hours.setData(name, e.target.value);
                                            hours.clearErrors(name);
                                        }}
                                    />
                                    <InputError message={hours.errors[name]} />
                                </FormField>
                            ))}
                        </div>

                        <fieldset className="mt-4 grid gap-2">
                            <legend className="text-muted-foreground mb-1.5 text-xs font-bold tracking-[0.08em] uppercase">
                                Dias de atendimento
                            </legend>
                            <div className="grid grid-cols-2 gap-2">
                                {weekdays.map(({ iso, label }) => (
                                    <div key={iso} className="flex items-center gap-2">
                                        <Checkbox
                                            id={`day_${iso}`}
                                            checked={hours.data.operating_days.includes(iso)}
                                            onCheckedChange={(checked) => toggleDay(iso, checked === true)}
                                        />
                                        <Label htmlFor={`day_${iso}`} className="text-sm font-normal">
                                            {label}
                                        </Label>
                                    </div>
                                ))}
                            </div>
                            <InputError message={daysError} />
                        </fieldset>

                        <div className="mt-4 flex items-center justify-end gap-3">
                            <Saved show={hours.recentlySuccessful} />
                            <Button type="submit" disabled={hours.processing}>
                                Guardar horário
                            </Button>
                        </div>
                    </Panel>
                </form>
            </div>
        </AppLayout>
    );
}
