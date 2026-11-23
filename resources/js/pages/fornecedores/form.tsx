import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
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

            <div className="max-w-xl space-y-6 p-4">
                <HeadingSmall title={title} description="Só o nome é obrigatório." />

                <form onSubmit={submit} className="space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Nome</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="phone">Telefone</Label>
                        <Input id="phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        <InputError message={errors.phone} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="nif">NIF</Label>
                        <Input id="nif" inputMode="numeric" value={data.nif} onChange={(e) => setData('nif', e.target.value)} />
                        <InputError message={errors.nif} />
                    </div>

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>Guardar</Button>
                        <Button asChild variant="ghost">
                            <Link href="/fornecedores">Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
