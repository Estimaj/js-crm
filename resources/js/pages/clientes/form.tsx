import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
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

interface ClientFileItem {
    id: number;
    name: string;
    mime_type: string;
    size_bytes: number;
    uploaded_by: string;
    uploaded_at: string;
}

export default function ClientesForm({ client, files = [] }: { client: ClientValues | null; files?: ClientFileItem[] }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: client?.name ?? '',
        phone: client?.phone ?? '',
        email: client?.email ?? '',
        nif: client?.nif ?? '',
        birth_date: client?.birth_date ?? '',
        notes: client?.notes ?? '',
    });

    const title = client ? 'Editar cliente' : 'Novo cliente';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clientes', href: '/clientes' },
        { title, href: client ? `/clientes/${client.id}/edit` : '/clientes/create' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (client) {
            put(`/clientes/${client.id}`);
        } else {
            post('/clientes');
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

                    <div className="grid gap-2">
                        <Label htmlFor="birth_date">Data de nascimento</Label>
                        <Input id="birth_date" type="date" value={data.birth_date} onChange={(e) => setData('birth_date', e.target.value)} />
                        <InputError message={errors.birth_date} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="notes">Notas</Label>
                        <textarea
                            id="notes"
                            rows={4}
                            className="rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                        />
                        <InputError message={errors.notes} />
                    </div>

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>Guardar</Button>
                        <Button asChild variant="ghost">
                            <Link href="/clientes">Cancelar</Link>
                        </Button>
                    </div>
                </form>

                {client && <ClientFiles clientId={client.id} files={files} />}
            </div>
        </AppLayout>
    );
}

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

function ClientFiles({ clientId, files }: { clientId: number; files: ClientFileItem[] }) {
    const { data, setData, post, errors, processing, reset } = useForm<{ file: File | null }>({ file: null });
    const base = `/clientes/${clientId}/ficheiros`;

    const upload: FormEventHandler = (e) => {
        e.preventDefault();

        post(base, { forceFormData: true, preserveScroll: true, onSuccess: () => reset() });
    };

    const remove = (file: ClientFileItem) => {
        if (confirm(`Remover o ficheiro "${file.name}"?`)) {
            router.delete(`${base}/${file.id}`, { preserveScroll: true });
        }
    };

    return (
        <section className="space-y-4 border-t pt-6">
            <HeadingSmall title="Ficheiros" description="Documentos e fotografias do cliente, como consentimentos e fotos antes e depois." />

            <form onSubmit={upload} className="space-y-2">
                <Label htmlFor="file">Novo ficheiro</Label>
                <div className="flex items-center gap-2">
                    <Input
                        key={data.file ? 'filled' : 'empty'}
                        id="file"
                        type="file"
                        onChange={(e) => setData('file', e.target.files?.[0] ?? null)}
                    />
                    <Button disabled={processing || data.file === null}>Carregar</Button>
                </div>
                <InputError message={errors.file} />
            </form>

            {files.length === 0 ? (
                <p className="text-muted-foreground text-sm">Sem ficheiros.</p>
            ) : (
                <ul className="divide-y rounded-md border">
                    {files.map((file) => (
                        <li key={file.id} className="flex items-center justify-between gap-4 p-3 text-sm">
                            <div className="min-w-0">
                                <a href={`${base}/${file.id}`} className="block truncate font-medium underline">
                                    {file.name}
                                </a>
                                <span className="text-muted-foreground">
                                    {file.mime_type} · {formatSize(file.size_bytes)} · {file.uploaded_by} · {file.uploaded_at}
                                </span>
                            </div>
                            <Button type="button" variant="ghost" size="sm" onClick={() => remove(file)}>
                                Remover
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
