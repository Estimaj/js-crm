import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Serviços e Preços', href: '/services' },
    { title: 'Categorias', href: '/service-categories' },
];

interface CategoryRow {
    id: number;
    name: string;
    services_count: number;
    archived: boolean;
}

function CreateForm() {
    const { data, setData, post, errors, processing, reset } = useForm({ name: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/service-categories', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="mb-4 flex max-w-xl items-start gap-2">
            <FormField label="Nova categoria" htmlFor="new-category" className="flex-1">
                <Input id="new-category" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                <InputError message={errors.name} />
            </FormField>
            <Button type="submit" disabled={processing} className="mt-[1.375rem]">
                Criar categoria
            </Button>
        </form>
    );
}

function RenameForm({ category, onDone }: { category: CategoryRow; onDone: () => void }) {
    const { data, setData, put, errors, processing } = useForm({ name: category.name });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(`/service-categories/${category.id}`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-start gap-2">
            <div className="grid min-w-0 flex-1 basis-full gap-1.5 sm:basis-48">
                <Input aria-label={`Nome de ${category.name}`} value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus />
                <InputError message={errors.name} />
            </div>
            <Button type="submit" disabled={processing}>
                Guardar
            </Button>
            <Button type="button" variant="outline" onClick={onDone}>
                Cancelar
            </Button>
        </form>
    );
}

function ReplaceForm({ category, targets, onDone }: { category: CategoryRow; targets: CategoryRow[]; onDone: () => void }) {
    const { data, setData, post, errors, processing, clearErrors } = useForm({ target_id: '' });

    // A chosen target that is archived or deleted while the form is open drops out of the list: forget it.
    useEffect(() => {
        if (data.target_id !== '' && !targets.some((t) => String(t.id) === data.target_id)) {
            setData('target_id', '');
            clearErrors();
        }
    }, [targets, data.target_id, setData, clearErrors]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(`/service-categories/${category.id}/replace`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-start gap-2">
            <div className="grid min-w-0 flex-1 basis-full gap-1.5 sm:basis-48">
                <select
                    aria-label={`Categoria de destino para ${category.name}`}
                    value={data.target_id}
                    onChange={(e) => {
                        setData('target_id', e.target.value);
                        clearErrors('target_id');
                    }}
                    className="border-input bg-background h-9 w-full max-w-full min-w-0 rounded-md border px-3 text-sm"
                >
                    <option value="">Mover serviços de "{category.name}" para…</option>
                    {targets.map((target) => (
                        <option key={target.id} value={target.id}>
                            {target.name}
                        </option>
                    ))}
                </select>
                <InputError message={errors.target_id} />
                {targets.length === 0 && (
                    <p className="text-muted-foreground text-sm break-words whitespace-normal">
                        Não há outra categoria ativa para receber os serviços.
                    </p>
                )}
            </div>
            <Button type="submit" disabled={processing || targets.length === 0}>
                Substituir
            </Button>
            <Button type="button" variant="outline" onClick={onDone}>
                Cancelar
            </Button>
        </form>
    );
}

export default function ServiceCategoriesIndex({ categories }: { categories: CategoryRow[] }) {
    // One inline form at a time: rename or replace, on a single row.
    const [open, setOpen] = useState<{ kind: 'rename' | 'replace'; id: number } | null>(null);
    const activeIds = useMemo(() => categories.filter((c) => !c.archived).map((c) => c.id), [categories]);
    const [restoreError, setRestoreError] = useState<{ id: number; message: string } | null>(null);

    const notice = (usePage().props as { flash?: { notice?: string | null } }).flash?.notice;

    const remove = (category: CategoryRow) => {
        if (window.confirm(`Eliminar "${category.name}"? Se já foi usada por um serviço ou marcação, é arquivada em vez de eliminada.`)) {
            router.delete(`/service-categories/${category.id}`, { preserveScroll: true });
        }
    };

    const restore = (category: CategoryRow) => {
        setRestoreError(null);
        router.post(
            `/service-categories/${category.id}/restore`,
            {},
            {
                preserveScroll: true,
                onError: (errors) => setRestoreError({ id: category.id, message: errors.name }),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Categorias" />

            <PageHeader label="Catálogo do salão" title="Categorias" subtitle="Agrupe os seus serviços por categoria.">
                <Button asChild variant="outline">
                    <Link href="/services">Serviços</Link>
                </Button>
            </PageHeader>

            {notice && (
                <p role="status" className="mb-4 max-w-xl text-sm">
                    {notice}
                </p>
            )}

            <CreateForm />

            <TableCard>
                {categories.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-6 text-sm">Ainda não há categorias.</p>
                ) : (
                    <table>
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Serviços</th>
                                <th>
                                    <span className="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {categories.map((category) => (
                                <tr key={category.id}>
                                    {open?.kind === 'rename' && open.id === category.id ? (
                                        <td colSpan={3}>
                                            <RenameForm category={category} onDone={() => setOpen(null)} />
                                        </td>
                                    ) : open?.kind === 'replace' && open.id === category.id ? (
                                        <td colSpan={3} className="max-w-0 whitespace-normal sm:max-w-none">
                                            <ReplaceForm
                                                category={category}
                                                targets={categories.filter((c) => !c.archived && c.id !== category.id)}
                                                onDone={() => setOpen(null)}
                                            />
                                        </td>
                                    ) : (
                                        <>
                                            <td className="max-w-[9rem] break-words whitespace-normal sm:max-w-none">
                                                <strong className={category.archived ? 'text-muted-foreground' : undefined}>{category.name}</strong>
                                                {category.archived && (
                                                    <span className="text-muted-foreground block text-xs sm:ml-2 sm:inline">Arquivada</span>
                                                )}
                                                {restoreError?.id === category.id && (
                                                    <InputError message={restoreError.message} className="mt-1 max-w-[11rem] whitespace-normal" />
                                                )}
                                            </td>
                                            <td>{category.services_count}</td>
                                            <td>
                                                <div className="flex flex-wrap justify-end gap-2">
                                                    {category.archived ? (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            aria-label={`Restaurar ${category.name}`}
                                                            onClick={() => restore(category)}
                                                        >
                                                            Restaurar
                                                        </Button>
                                                    ) : (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                aria-label={`Renomear ${category.name}`}
                                                                onClick={() => setOpen({ kind: 'rename', id: category.id })}
                                                            >
                                                                Renomear
                                                            </Button>
                                                            {activeIds.some((id) => id !== category.id) && (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    aria-label={`Substituir ${category.name}`}
                                                                    onClick={() => setOpen({ kind: 'replace', id: category.id })}
                                                                >
                                                                    Substituir
                                                                </Button>
                                                            )}
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                aria-label={`Eliminar ${category.name}`}
                                                                onClick={() => remove(category)}
                                                            >
                                                                Eliminar
                                                            </Button>
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                        </>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </TableCard>
        </AppLayout>
    );
}
