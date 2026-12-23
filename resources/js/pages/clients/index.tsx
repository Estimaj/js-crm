import InputError from '@/components/input-error';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { RowMenu, TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useConfirmation } from '@/hooks/use-confirmation';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Repeat, UserPlus, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Clientes', href: '/clients' }];

interface ClientRow {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    visits: number;
    last_visit: string | null;
}

interface Summary {
    clients: number;
    returning_share: number | null;
    new_this_month: number;
}

export default function ClientsIndex({
    clients,
    search,
    sort,
    summary,
}: {
    clients: Paginator<ClientRow>;
    search: string;
    sort: 'name' | 'visit';
    summary: Summary;
}) {
    const getInitials = useInitials();
    const [query, setQuery] = useState(search);
    const firstRenderRef = useRef(true);

    const load = (nextSearch: string, nextSort: string) => {
        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') params.search = nextSearch;
        if (nextSort !== 'name') params.sort = nextSort;

        router.get('/clients', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    // Search as the user types; a new search goes back to the first page.
    useEffect(() => {
        if (firstRenderRef.current) {
            firstRenderRef.current = false;
            return;
        }

        const timer = setTimeout(() => load(query, sort), 300);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query]);

    const { ask, errorFor, dialog } = useConfirmation();

    const archive = (client: ClientRow) =>
        ask({
            key: client.id,
            label: 'Arquivar cliente',
            title: `Arquivar "${client.name}"?`,
            description: 'Deixa de aparecer na lista, mas o histórico é mantido.',
            confirmLabel: 'Arquivar',
            run: (callbacks) => router.delete(`/clients/${client.id}`, { ...callbacks, preserveScroll: true }),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Clientes" />

            <PageHeader label="Relação e fidelização" title="Clientes" subtitle="Conheça melhor quem confia no seu trabalho.">
                <Button asChild>
                    <Link href="/clients/create">Novo cliente</Link>
                </Button>
            </PageHeader>

            <div className="mb-6 grid gap-4 sm:grid-cols-3">
                <NumberCard icon={Users} label="Clientes" value={String(summary.clients)} footer="registados" />
                <NumberCard
                    icon={Repeat}
                    label="Recorrentes"
                    value={summary.returning_share === null ? '—' : `${summary.returning_share}%`}
                    footer="últimos 90 dias"
                />
                <NumberCard icon={UserPlus} label="Novos este mês" value={String(summary.new_this_month)} />
            </div>

            <TableCard
                search={{ value: query, onChange: setQuery, placeholder: 'Pesquisar por nome ou telefone' }}
                sort={{
                    value: sort,
                    onChange: (value) => load(query, value),
                    options: [
                        { value: 'name', label: 'Nome' },
                        { value: 'visit', label: 'Última visita' },
                    ],
                }}
                paginator={clients}
            >
                {clients.data.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-6 text-sm">
                        {search === '' ? 'Ainda não há clientes.' : 'Nenhum cliente encontrado.'}
                    </p>
                ) : (
                    <table>
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Telefone</th>
                                <th>Última visita</th>
                                <th>Visitas</th>
                                <th>
                                    <span className="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {clients.data.map((client) => (
                                <tr key={client.id}>
                                    <td>
                                        <Link href={`/clients/${client.id}`} className="flex items-center gap-3">
                                            <span
                                                aria-hidden
                                                className="grid size-9 shrink-0 place-items-center rounded-full bg-[#f4eee8] text-xs font-semibold text-[#7b5f46]"
                                            >
                                                {getInitials(client.name)}
                                            </span>
                                            <span className="min-w-0">
                                                <strong className="block">{client.name}</strong>
                                                {client.email && <span className="text-muted-foreground block text-xs">{client.email}</span>}
                                            </span>
                                        </Link>
                                        <InputError message={errorFor(client.id)} className="mt-1" />
                                    </td>
                                    <td>{client.phone ?? '—'}</td>
                                    <td>{client.last_visit ?? '—'}</td>
                                    <td>{client.visits}</td>
                                    <td className="text-right">
                                        <RowMenu label={`Ações de ${client.name}`}>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/clients/${client.id}`}>Ver ficha</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem asChild>
                                                <Link href={`/clients/${client.id}/edit`}>Editar</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => archive(client)}>Arquivar</DropdownMenuItem>
                                        </RowMenu>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </TableCard>

            {dialog}
        </AppLayout>
    );
}
