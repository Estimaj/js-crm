import DuplicateClientWarning from '@/components/duplicate-client-warning';
import { FormActions, FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import { useDuplicateClientCheck } from '@/hooks/use-duplicate-client-check';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ClientValues {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    nif: string | null;
    birth_date: string | null;
    notes: string | null;
}

export default function ClientsForm({ client }: { client: ClientValues | null }) {
    const { data, setData, post, put, errors, clearErrors, processing } = useForm({
        name: client?.name ?? '',
        phone: client?.phone ?? '',
        email: client?.email ?? '',
        nif: client?.nif ?? '',
        birth_date: client?.birth_date ?? '',
        notes: client?.notes ?? '',
    });

    // Editar cliente leaves its own Client out of the check, so its own name or phone never warns about itself.
    const duplicates = useDuplicateClientCheck({
        values: { name: data.name, phone: data.phone },
        excludeClientId: client?.id ?? null,
    });

    const title = client ? 'Editar cliente' : 'Novo cliente';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clientes', href: '/clients' },
        { title, href: client ? `/clients/${client.id}/edit` : '/clients/create' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (client) {
            put(`/clients/${client.id}`);
        } else {
            post('/clients');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <PageHeader label="Relação e fidelização" title={title} subtitle="Só o nome é obrigatório." />

            <FormCard className="max-w-xl">
                <form onSubmit={submit} className="space-y-5">
                    <FormField label="Nome" htmlFor="name">
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(e) => {
                                setData('name', e.target.value);
                                clearErrors('name');
                                duplicates.markChanged('name');
                            }}
                            onBlur={(e) => duplicates.leftField('name', e.target.value)}
                            required
                        />
                        {errors.name ? <InputError message={errors.name} /> : <DuplicateClientWarning show={duplicates.flags.name} />}
                    </FormField>

                    <FormField label="Telefone" htmlFor="phone">
                        <Input
                            id="phone"
                            type="tel"
                            value={data.phone}
                            onChange={(e) => {
                                setData('phone', e.target.value);
                                clearErrors('phone');
                                duplicates.markChanged('phone');
                            }}
                            onBlur={(e) => duplicates.leftField('phone', e.target.value)}
                        />
                        {errors.phone ? <InputError message={errors.phone} /> : <DuplicateClientWarning show={duplicates.flags.phone} />}
                    </FormField>

                    <FormField label="Email" htmlFor="email">
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </FormField>

                    <FormField label="NIF" htmlFor="nif">
                        <Input id="nif" inputMode="numeric" value={data.nif} onChange={(e) => setData('nif', e.target.value)} />
                        <InputError message={errors.nif} />
                    </FormField>

                    <FormField label="Data de nascimento" htmlFor="birth_date">
                        <Input id="birth_date" type="date" value={data.birth_date} onChange={(e) => setData('birth_date', e.target.value)} />
                        <InputError message={errors.birth_date} />
                    </FormField>

                    <FormField label="Notas" htmlFor="notes">
                        <textarea
                            id="notes"
                            rows={4}
                            className="rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                        />
                        <InputError message={errors.notes} />
                    </FormField>

                    <FormActions processing={processing} cancelHref="/clients" />
                </form>
            </FormCard>
        </AppLayout>
    );
}
