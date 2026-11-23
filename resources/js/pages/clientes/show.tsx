import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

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
    cancelled: 'Cancelada',
};

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

function Detail({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="text-sm">{value || '—'}</dd>
        </div>
    );
}

function AppointmentList({ title, rows, empty }: { title: string; rows: AppointmentRow[]; empty: string }) {
    return (
        <section className="space-y-2">
            <HeadingSmall title={title} />
            {rows.length === 0 ? (
                <p className="text-muted-foreground text-sm">{empty}</p>
            ) : (
                <ul className="divide-y rounded-md border">
                    {rows.map((row) => (
                        <li key={row.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                            <span>
                                {row.date} {row.time} · {row.service}
                            </span>
                            <span className="text-muted-foreground">
                                {STATUS_LABELS[row.status] ?? row.status} · {row.price_label}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export default function ClientesShow({
    client,
    visits,
    upcoming,
    cancelled,
    value_by_service,
    total_label,
    outstanding_label,
    files,
}: {
    client: ClientDetails;
    visits: Visit[];
    upcoming: AppointmentRow[];
    cancelled: AppointmentRow[];
    value_by_service: ServiceValue[];
    total_label: string;
    outstanding_label: string;
    files: ClientFileItem[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clientes', href: '/clientes' },
        { title: client.name, href: `/clientes/${client.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ficha de ${client.name}`} />

            <div className="max-w-3xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">{client.name}</h1>
                        {client.archived && <p className="text-muted-foreground text-sm">Cliente arquivado</p>}
                    </div>
                    {!client.archived && (
                        <div className="flex gap-2">
                            <Button asChild>
                                <Link href={`/agenda?client=${client.id}`}>Nova marcação</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={`/clientes/${client.id}/edit`}>Editar</Link>
                            </Button>
                        </div>
                    )}
                </div>

                <section className="space-y-3">
                    <dl className="grid gap-3 sm:grid-cols-3">
                        <Detail label="Telefone" value={client.phone} />
                        <Detail label="Email" value={client.email} />
                        <Detail label="NIF" value={client.nif} />
                        <Detail label="Data de nascimento" value={client.birth_date} />
                    </dl>
                    <div>
                        <h2 className="text-muted-foreground text-xs">Notas</h2>
                        <p className="text-sm whitespace-pre-wrap">{client.notes || '—'}</p>
                    </div>
                    <div>
                        <h2 className="text-muted-foreground text-xs">Fórmula de cor atual</h2>
                        <p className="text-sm whitespace-pre-wrap">{client.colour_formula || '—'}</p>
                    </div>
                </section>

                <section className="grid gap-4 sm:grid-cols-2">
                    <div className="rounded-md border p-3">
                        <div className="text-muted-foreground text-xs">Valor das visitas</div>
                        <div className="text-lg font-semibold">{total_label}</div>
                    </div>
                    <div className="rounded-md border p-3">
                        <div className="text-muted-foreground text-xs">Em dívida</div>
                        <div className="text-lg font-semibold">{outstanding_label}</div>
                    </div>
                </section>

                <section className="space-y-2">
                    <HeadingSmall title="Valor por serviço" />
                    {value_by_service.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Sem visitas.</p>
                    ) : (
                        <ul className="divide-y rounded-md border">
                            {value_by_service.map((row) => (
                                <li key={row.service} className="flex justify-between gap-2 p-3 text-sm">
                                    <span>
                                        {row.service} <span className="text-muted-foreground">({row.visits})</span>
                                    </span>
                                    <span>{row.total_label}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-2">
                    <HeadingSmall title="Visitas" />
                    {visits.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Sem visitas.</p>
                    ) : (
                        <ul className="divide-y rounded-md border">
                            {visits.map((visit) => (
                                <li key={visit.id} className="space-y-1 p-3 text-sm">
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <span className="font-medium">
                                            {visit.date} · {visit.service} · {visit.staff}
                                        </span>
                                        <span>
                                            {visit.price_label}
                                            {visit.outstanding_label !== '0,00 €' && (
                                                <span className="text-muted-foreground"> · em dívida {visit.outstanding_label}</span>
                                            )}
                                        </span>
                                    </div>
                                    {visit.colour_formula && <p className="whitespace-pre-wrap">Fórmula: {visit.colour_formula}</p>}
                                    {visit.notes && <p className="text-muted-foreground whitespace-pre-wrap">{visit.notes}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <AppointmentList title="Próximas marcações" rows={upcoming} empty="Sem marcações futuras." />
                <AppointmentList title="Marcações canceladas" rows={cancelled} empty="Sem marcações canceladas." />

                <section className="space-y-2">
                    <HeadingSmall title="Ficheiros" />
                    {files.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Sem ficheiros.</p>
                    ) : (
                        <ul className="divide-y rounded-md border">
                            {files.map((file) => (
                                <li key={file.id} className="p-3 text-sm">
                                    <a href={`/clientes/${client.id}/ficheiros/${file.id}`} className="block truncate font-medium underline">
                                        {file.name}
                                    </a>
                                    <span className="text-muted-foreground">
                                        {file.mime_type} · {formatSize(file.size_bytes)} · {file.uploaded_by} · {file.uploaded_at}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {!client.archived && (
                        <p className="text-muted-foreground text-xs">
                            Para carregar ou remover ficheiros, use{' '}
                            <Link href={`/clientes/${client.id}/edit`} className="underline">
                                Editar
                            </Link>
                            .
                        </p>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
