import { PageHeader } from '@/components/page-header';
import SearchableSelect from '@/components/searchable-select';
import { ServiceCard, type ServiceRow } from '@/components/services/service-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type SelectOption } from '@/lib/option-search';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Serviços e preços', href: '/services' }];

// The category select's value for "Todas". Category values are numbers, so it never collides.
const ALL = 'all';

interface CategoryOption {
    id: number;
    name: string;
}

export default function ServicesIndex({
    services,
    categories,
    category,
    search,
}: {
    services: ServiceRow[];
    categories: CategoryOption[];
    category: number | null;
    search: string;
}) {
    const [query, setQuery] = useState(search);
    // The search text last sent to the server, so a typed search is sent once and a page that came back from the server is not sent again.
    const sentRef = useRef(search);
    // The category last chosen, which a search typed before the server answers must keep.
    const categoryRef = useRef(category);

    const categoryOptions: SelectOption[] = [
        { value: ALL, label: 'Todas' },
        ...categories.map((item) => ({ value: String(item.id), label: item.name })),
    ];
    const filtering = category !== null || search !== '';

    // Both filters live in the address, so a reload or going back keeps them.
    const visit = (nextCategory: number | null, nextSearch: string, replace: boolean) => {
        categoryRef.current = nextCategory;
        sentRef.current = nextSearch.trim();

        const params: Record<string, string | number> = {};

        if (nextCategory !== null) {
            params.category = nextCategory;
        }

        if (sentRef.current !== '') {
            params.search = sentRef.current;
        }

        router.get('/services', params, { preserveState: true, preserveScroll: true, replace });
    };

    const clear = () => {
        setQuery('');
        visit(null, '', false);
    };

    // Search as the user types.
    useEffect(() => {
        if (query.trim() === sentRef.current) {
            return;
        }

        const timer = setTimeout(() => visit(categoryRef.current, query, true), 300);

        return () => clearTimeout(timer);
    }, [query]);

    // The address changed under the page, as when going back: show its category and search.
    useEffect(() => {
        categoryRef.current = category;
    }, [category]);

    useEffect(() => {
        if (search !== sentRef.current) {
            sentRef.current = search;
            setQuery(search);
        }
    }, [search]);

    const { ask, errorFor, dialog } = useConfirmation();

    const archive = (service: ServiceRow) =>
        ask({
            key: service.id,
            label: 'Arquivar serviço',
            title: `Arquivar "${service.name}"?`,
            description: 'Deixa de aparecer na lista e na marcação, mas o histórico é mantido.',
            confirmLabel: 'Arquivar',
            run: (callbacks) => router.delete(`/services/${service.id}`, { ...callbacks, preserveScroll: true }),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Serviços e preços" />

            <PageHeader label="Catálogo do salão" title="Serviços e preços" subtitle="Os seus serviços, organizados num só lugar.">
                <Button asChild variant="outline">
                    <Link href="/service-categories">Categorias</Link>
                </Button>
                <Button asChild>
                    <Link href="/services/create">Novo serviço</Link>
                </Button>
            </PageHeader>

            <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center">
                {categories.length > 0 && (
                    <div className="w-full sm:w-[240px]">
                        <SearchableSelect
                            id="category_filter"
                            options={categoryOptions}
                            value={category === null ? ALL : String(category)}
                            onChange={(value) => visit(value === ALL ? null : Number(value), query, false)}
                            placeholder="Pesquisar categoria…"
                            emptyText="Nenhuma categoria encontrada."
                            label="Categoria"
                        />
                    </div>
                )}
                <div className="relative w-full sm:w-[300px]">
                    <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                    <Input
                        id="service_search"
                        type="search"
                        aria-label="Pesquisar por nome"
                        placeholder="Pesquisar por nome"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        className="pl-8"
                    />
                </div>
            </div>

            {services.length === 0 ? (
                <div className="bg-card text-muted-foreground rounded-[10px] border border-[#ece7e1] px-4 py-10 text-center text-sm">
                    {filtering ? (
                        <>
                            <p>Nenhum serviço corresponde a este filtro.</p>
                            <Button type="button" variant="outline" size="sm" className="mt-4" onClick={clear}>
                                Limpar filtros
                            </Button>
                        </>
                    ) : (
                        'Ainda não há serviços.'
                    )}
                </div>
            ) : (
                <ul className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {services.map((service) => (
                        <ServiceCard key={service.id} service={service} onArchive={archive} error={errorFor(service.id)} />
                    ))}
                </ul>
            )}

            {dialog}
        </AppLayout>
    );
}
