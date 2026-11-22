import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
        href: '/definicoes',
    },
];

export default function Definicoes({ hourly_rate }: { hourly_rate: string }) {
    const { data, setData, put, errors, processing, recentlySuccessful } = useForm({
        hourly_rate,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put('/definicoes', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Definições" />

            <div className="max-w-xl space-y-6 p-4">
                <HeadingSmall
                    title="Custo por hora"
                    description="O custo de mão de obra do salão por hora, usado no custo dos serviços e copiado para cada novo agendamento."
                />

                <form onSubmit={submit} className="space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="hourly_rate">Custo por hora (€)</Label>
                        <Input
                            id="hourly_rate"
                            inputMode="decimal"
                            className="mt-1 block w-full"
                            value={data.hourly_rate}
                            onChange={(e) => setData('hourly_rate', e.target.value)}
                            required
                            placeholder="0,00"
                        />
                        <InputError message={errors.hourly_rate} />
                    </div>

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>Guardar</Button>

                        <Transition
                            show={recentlySuccessful}
                            enter="transition ease-in-out"
                            enterFrom="opacity-0"
                            leave="transition ease-in-out"
                            leaveTo="opacity-0"
                        >
                            <p className="text-sm text-neutral-600">Guardado</p>
                        </Transition>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
