import { PageHeader } from '@/components/page-header';
import { ServiceCard, type ServiceRow } from '@/components/services/service-card';
import { Button } from '@/components/ui/button';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Serviços e Preços', href: '/services' }];

interface CategoryOption {
    id: number;
    name: string;
}

export default function ServicesIndex({
    services,
    categories,
    category,
}: {
    services: ServiceRow[];
    categories: CategoryOption[];
    category: number | null;
}) {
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
            <Head title="Serviços e Preços" />

            <PageHeader label="Catálogo do salão" title="Serviços e preços" subtitle="Os seus serviços, organizados num só lugar.">
                <Button asChild variant="outline">
                    <Link href="/service-categories">Categorias</Link>
                </Button>
                <Button asChild>
                    <Link href="/services/create">Novo serviço</Link>
                </Button>
            </PageHeader>

            {categories.length > 0 && (
                <div className="mb-4 flex flex-wrap items-center gap-2">
                    <Button asChild variant={category === null ? 'default' : 'outline'} size="sm">
                        <Link href="/services" preserveScroll>
                            Todas
                        </Link>
                    </Button>
                    {categories.map((item) => (
                        <Button key={item.id} asChild variant={category === item.id ? 'default' : 'outline'} size="sm">
                            <Link href={`/services?category=${item.id}`} preserveScroll>
                                {item.name}
                            </Link>
                        </Button>
                    ))}
                </div>
            )}

            {services.length === 0 ? (
                <div className="bg-card text-muted-foreground rounded-[10px] border border-[#ece7e1] px-4 py-10 text-center text-sm">
                    {category === null ? 'Ainda não há serviços.' : 'Não há serviços nesta categoria.'}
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
