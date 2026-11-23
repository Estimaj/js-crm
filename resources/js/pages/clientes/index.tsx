import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Clientes', href: '/clientes' }];

interface ClientRow {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    last_visit: string | null;
}

export default function ClientesIndex({ clients, search, sort }: { clients: ClientRow[]; search: string; sort: 'name' | 'visit' }) {
    const [query, setQuery] = useState(search);

    const load = (nextSearch: string, nextSort: string) => {
        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') params.search = nextSearch;
        if (nextSort !== 'name') params.sort = nextSort;

        router.get('/clientes', params, { preserveState: true, replace: true });
    };

    const submitSearch: FormEventHandler = (e) => {
        e.preventDefault();
        load(query, sort);
    };

    const archive = (client: ClientRow) => {
        if (window.confirm(`Arquivar "${client.name}"? Deixa de aparecer na lista, mas o histórico é mantido.`)) {
            router.delete(`/clientes/${client.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Clientes" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Clientes</h1>
                    <Button asChild>
                        <Link href="/clientes/create">Novo cliente</Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-4">
                    <form onSubmit={submitSearch} className="flex max-w-md flex-1 gap-2" role="search">
                        <Input
                            type="search"
                            aria-label="Pesquisar por nome ou telefone"
                            placeholder="Pesquisar por nome ou telefone"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                        />
                        <Button type="submit" variant="secondary">
                            Pesquisar
                        </Button>
                    </form>

                    <label className="flex items-center gap-2 text-sm">
                        Ordenar por
                        <select className="rounded-md border bg-transparent px-2 py-1.5" value={sort} onChange={(e) => load(query, e.target.value)}>
                            <option value="name">Nome</option>
                            <option value="visit">Última visita</option>
                        </select>
                    </label>
                </div>

                {clients.length === 0 ? (
                    <p className="text-sm text-neutral-600">{search === '' ? 'Ainda não há clientes.' : 'Nenhum cliente encontrado.'}</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-neutral-50 text-neutral-600">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Nome</th>
                                    <th className="px-4 py-2 font-medium">Telefone</th>
                                    <th className="px-4 py-2 font-medium">Email</th>
                                    <th className="px-4 py-2 font-medium">Última visita</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {clients.map((client) => (
                                    <tr key={client.id} className="border-b last:border-0">
                                        <td className="px-4 py-2 font-medium">
                                            <Link href={`/clientes/${client.id}`} className="hover:underline">
                                                {client.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-2">{client.phone}</td>
                                        <td className="px-4 py-2">{client.email}</td>
                                        <td className="px-4 py-2">{client.last_visit ?? '—'}</td>
                                        <td className="px-4 py-2 text-right">
                                            <Button asChild variant="ghost" size="sm">
                                                <Link href={`/clientes/${client.id}/edit`}>Editar</Link>
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => archive(client)}>
                                                Arquivar
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
