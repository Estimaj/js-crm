import InputError from '@/components/input-error';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { Panel } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { formatSize } from '@/lib/file-size';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarCheck, CircleAlert, Receipt, Wallet } from 'lucide-react';
import { FormEventHandler } from 'react';

interface ClientDetails {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    nif: string | null;
    birth_date: string | null;
    notes: string | null;
    colour_formula: string | null;
    archived: boolean;
}

interface AppointmentRow {
    id: number;
    date: string;
    time: string;
    service: string;
    status: string;
    price_label: string;
}

interface Visit extends AppointmentRow {
    staff: string;
    colour_formula: string | null;
    notes: string | null;
    outstanding_label: string;
    owes: boolean;
}

interface ServiceValue {
    service: string;
    visits: number;
    total_label: string;
}

interface ClientFileItem {
    id: number;
    name: string;
    mime_type: string;
    size_bytes: number;
    uploaded_by: string;
    uploaded_at: string;
}

const STATUS_LABELS: Record<string, string> = {
    pending: 'Pendente',
    confirmed: 'Confirmada',
};

function Detail({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-muted-foreground text-[11px] font-bold tracking-[0.08em] uppercase">{label}</dt>
            <dd className="mt-0.5 text-sm whitespace-pre-wrap">{value || '—'}</dd>
        </div>
    );
}

export default function ClientHistory({
    client,
    visits,
    upcoming,
    value_by_service,
    visit_count,
    total_label,
    average_label,
    outstanding_label,
    files,
}: {
    client: ClientDetails;
    visits: Visit[];
    upcoming: AppointmentRow[];
    value_by_service: ServiceValue[];
    visit_count: number;
    total_label: string;
    average_label: string | null;
    outstanding_label: string;
    files: ClientFileItem[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clientes', href: '/clients' },
        { title: client.name, href: `/clients/${client.id}` },
    ];
    const contact = [client.phone, client.email].filter(Boolean).join(' · ');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ficha de ${client.name}`} />

            <PageHeader
                label="Ficha de cliente"
                title={client.name}
                subtitle={[contact, client.archived ? 'Cliente arquivado' : ''].filter(Boolean).join(' · ') || undefined}
            >
                <Button asChild variant="outline">
                    <Link href="/clients">Voltar aos clientes</Link>
                </Button>
                {!client.archived && (
                    <>
                        <Button asChild variant="outline">
                            <Link href={`/clients/${client.id}/edit`}>Editar</Link>
                        </Button>
                        <Button asChild>
                            <Link href={`/appointments?client=${client.id}`}>Nova marcação</Link>
                        </Button>
                    </>
                )}
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <NumberCard icon={CalendarCheck} label="Visitas" value={String(visit_count)} />
                <NumberCard icon={Wallet} label="Valor das visitas" value={total_label} />
                <NumberCard icon={Receipt} label="Ticket médio" value={average_label ?? '—'} />
                <NumberCard icon={CircleAlert} label="Em dívida" value={outstanding_label} />
            </div>

            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                <div className="space-y-4">
                    <Panel title="Próximas marcações">
                        {upcoming.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Sem marcações futuras.</p>
                        ) : (
                            <ul className="divide-y divide-[#f1eeea]">
                                {upcoming.map((row) => (
                                    <li key={row.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                        <span>
                                            <strong className="font-semibold text-[#51453c]">{row.service}</strong>
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {row.date} {row.time}
                                            </span>
                                        </span>
                                        <span className="text-muted-foreground">
                                            {STATUS_LABELS[row.status] ?? row.status} · {row.price_label}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel title="Histórico de visitas">
                        {visits.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Sem visitas.</p>
                        ) : (
                            <ul className="space-y-3">
                                {visits.map((visit) => (
                                    <li key={visit.id} className="space-y-1 rounded-lg border border-[#f1eeea] p-3 text-sm">
                                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                                            <strong className="font-semibold text-[#51453c]">{visit.service}</strong>
                                            <span className="font-semibold text-[#51453c]">{visit.price_label}</span>
                                        </div>
                                        <div className="text-muted-foreground flex flex-wrap justify-between gap-2 text-xs">
                                            <span>
                                                {visit.date} · {visit.staff}
                                            </span>
                                            {visit.owes && <span>Em dívida {visit.outstanding_label}</span>}
                                        </div>
                                        {visit.colour_formula && <p className="whitespace-pre-wrap">Fórmula: {visit.colour_formula}</p>}
                                        {visit.notes && <p className="text-muted-foreground whitespace-pre-wrap">{visit.notes}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="space-y-4">
                    <Panel title="Dados">
                        <dl className="space-y-3">
                            <Detail label="NIF" value={client.nif} />
                            <Detail label="Data de nascimento" value={client.birth_date} />
                            <Detail label="Fórmula de cor atual" value={client.colour_formula} />
                            <Detail label="Notas" value={client.notes} />
                        </dl>
                    </Panel>

                    <Panel title="Valor por serviço">
                        {value_by_service.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Sem visitas.</p>
                        ) : (
                            <ul className="divide-y divide-[#f1eeea]">
                                {value_by_service.map((row) => (
                                    <li key={row.service} className="flex justify-between gap-2 py-2 text-sm">
                                        <span>
                                            {row.service} <span className="text-muted-foreground">({row.visits})</span>
                                        </span>
                                        <span>{row.total_label}</span>
                                    </li>
                                ))}
                                <li className="flex justify-between gap-2 pt-2 text-sm font-semibold text-[#51453c]">
                                    <span>Total</span>
                                    <span>{total_label}</span>
                                </li>
                            </ul>
                        )}
                    </Panel>

                    <ClientFiles clientId={client.id} files={files} readOnly={client.archived} />
                </div>
            </div>
        </AppLayout>
    );
}

function ClientFiles({ clientId, files, readOnly }: { clientId: number; files: ClientFileItem[]; readOnly: boolean }) {
    const { data, setData, post, errors, processing, reset } = useForm<{ file: File | null }>({ file: null });
    const base = `/clients/${clientId}/files`;

    const upload: FormEventHandler = (e) => {
        e.preventDefault();

        post(base, { forceFormData: true, preserveScroll: true, onSuccess: () => reset() });
    };

    const { ask, errorFor, dialog } = useConfirmation();

    const remove = (file: ClientFileItem, opener: HTMLElement) =>
        ask({
            opener,
            key: file.id,
            label: 'Remover ficheiro',
            title: `Remover o ficheiro "${file.name}"?`,
            confirmLabel: 'Remover',
            run: (callbacks) => router.delete(`${base}/${file.id}`, { ...callbacks, preserveScroll: true }),
        });

    return (
        <Panel title="Ficheiros" subtitle="Consentimentos e fotos antes e depois.">
            {!readOnly && (
                <form onSubmit={upload} className="mb-3 space-y-2">
                    <Label htmlFor="file" className="sr-only">
                        Novo ficheiro
                    </Label>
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
            )}

            {files.length === 0 ? (
                <p className="text-muted-foreground text-sm">Sem ficheiros.</p>
            ) : (
                <ul className="divide-y divide-[#f1eeea]">
                    {files.map((file) => (
                        <li key={file.id} className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                            <div className="min-w-0">
                                <a href={`${base}/${file.id}`} className="block truncate font-medium underline">
                                    {file.name}
                                </a>
                                <span className="text-muted-foreground text-xs">
                                    {formatSize(file.size_bytes)} · {file.uploaded_by} · {file.uploaded_at}
                                </span>
                            </div>
                            {!readOnly && (
                                <Button type="button" variant="ghost" size="sm" onClick={(event) => remove(file, event.currentTarget)}>
                                    Remover
                                </Button>
                            )}
                            <InputError message={errorFor(file.id)} className="basis-full" />
                        </li>
                    ))}
                </ul>
            )}

            {dialog}
        </Panel>
    );
}
