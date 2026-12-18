import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { RowMenu } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useConfirmation } from '@/hooks/use-confirmation';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Clock, Sparkles } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Serviços e Preços', href: '/services' }];

interface ServiceRow {
    id: number;
    name: string;
    category_name: string;
    category_background: string;
    category_text: string;
    duration: string;
    price: string;
    cost: string;
    margin_percent: number | null;
    uses_colour_formula: boolean;
}

interface CategoryOption {
    id: number;
    name: string;
}

// v0's card tints, in turn.
const tints = ['bg-mocha-soft text-mocha', 'bg-sage-soft text-sage', 'bg-amber-soft text-amber', 'bg-stone-soft text-stone'];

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
                    {services.map((service, index) => (
                        <li
                            key={service.id}
                            className="bg-card overflow-hidden rounded-[10px] border border-[#ece7e1] shadow-[0_2px_6px_rgba(55,35,21,0.02)]"
                        >
                            <div className={cn('flex h-20 items-start justify-between p-3', tints[index % tints.length])}>
                                <Sparkles aria-hidden className="size-5" />
                                <RowMenu label={`Ações de ${service.name}`}>
                                    <DropdownMenuItem asChild>
                                        <Link href={`/services/${service.id}/edit`}>Editar</Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => archive(service)}>Arquivar</DropdownMenuItem>
                                </RowMenu>
                            </div>

                            <div className="p-4">
                                {service.uses_colour_formula && (
                                    <div className="text-muted-foreground mb-1 text-[11px] font-bold tracking-[0.08em] uppercase">Fórmula de cor</div>
                                )}
                                <h2 className="font-serif text-xl text-[#3c3029]">{service.name}</h2>
                                <InputError message={errorFor(service.id)} className="mt-1" />
                                <div className="mt-3 flex items-center justify-between text-sm text-[#6f655d]">
                                    <span className="flex items-center gap-1.5">
                                        <Clock aria-hidden className="size-4" />
                                        {service.duration}
                                    </span>
                                    <strong className="font-semibold text-[#51453c]">{service.price}</strong>
                                </div>
                            </div>

                            <div className="text-muted-foreground flex items-center justify-between border-t border-[#f1eeea] px-4 py-3 text-xs">
                                <span>Custo {service.cost}</span>
                                {service.margin_percent !== null && (
                                    <span>
                                        Margem{' '}
                                        <strong className={cn('font-bold', service.margin_percent < 0 ? 'text-red-600' : 'text-[#51453c]')}>
                                            {service.margin_percent}%
                                        </strong>
                                    </span>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {dialog}
        </AppLayout>
    );
}
