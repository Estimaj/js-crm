import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Panel } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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

export default function Configuration({ hourly_rate }: { hourly_rate: string }) {
    const { data, setData, put, errors, processing, recentlySuccessful } = useForm({
        hourly_rate,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put('/configuration', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Definições" />

            <PageHeader label="Preferências do salão" title="Definições" subtitle="Personalize o funcionamento do seu espaço.">
                <Transition
                    show={recentlySuccessful}
                    enter="transition ease-in-out"
                    enterFrom="opacity-0"
                    leave="transition ease-in-out"
                    leaveTo="opacity-0"
                >
                    <p className="text-muted-foreground text-sm">Guardado</p>
                </Transition>
                <Button type="submit" form="configuration-form" disabled={processing}>
                    Guardar alterações
                </Button>
            </PageHeader>

            <form id="configuration-form" onSubmit={submit} className="max-w-xl">
                <Panel
                    title="Custos"
                    subtitle="O custo de mão de obra do salão por hora, usado no custo dos serviços e copiado para cada nova marcação."
                >
                    <FormField label="Custo por hora (€)" htmlFor="hourly_rate">
                        <Input
                            id="hourly_rate"
                            inputMode="decimal"
                            value={data.hourly_rate}
                            onChange={(e) => setData('hourly_rate', e.target.value)}
                            required
                            placeholder="0,00"
                        />
                        <InputError message={errors.hourly_rate} />
                    </FormField>
                </Panel>
            </form>
        </AppLayout>
    );
}
