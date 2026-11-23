import { FormActions, FormCard, FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface SupplierValues {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    nif: string | null;
}

export default function FornecedoresForm({ supplier }: { supplier: SupplierValues | null }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: supplier?.name ?? '',
        phone: supplier?.phone ?? '',
        email: supplier?.email ?? '',
        nif: supplier?.nif ?? '',
    });

    const title = supplier ? 'Editar fornecedor' : 'Novo fornecedor';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Fornecedores', href: '/fornecedores' },
        { title, href: supplier ? `/fornecedores/${supplier.id}/edit` : '/fornecedores/create' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (supplier) {
            put(`/fornecedores/${supplier.id}`);
        } else {
            post('/fornecedores');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <PageHeader label="Parceiros do salão" title={title} subtitle="Só o nome é obrigatório." />

            <FormCard className="max-w-xl">
                <form onSubmit={submit} className="space-y-5">
                    <FormField label="Nome" htmlFor="name">
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </FormField>

                    <FormField label="Telefone" htmlFor="phone">
                        <Input id="phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        <InputError message={errors.phone} />
                    </FormField>

                    <FormField label="Email" htmlFor="email">
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </FormField>

                    <FormField label="NIF" htmlFor="nif">
                        <Input id="nif" inputMode="numeric" value={data.nif} onChange={(e) => setData('nif', e.target.value)} />
                        <InputError message={errors.nif} />
                    </FormField>

                    <FormActions processing={processing} cancelHref="/fornecedores" />
                </form>
            </FormCard>
        </AppLayout>
    );
}
