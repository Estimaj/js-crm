import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Serviços e Preços', href: '/servicos' }];

interface ServiceRow {
    id: number;
    name: string;
    duration_minutes: number;
    price: string;
    cost: string;
    margin: string;
    negative_margin: boolean;
    uses_colour_formula: boolean;
}

export default function ServicosIndex({ services }: { services: ServiceRow[] }) {
    const archive = (service: ServiceRow) => {
        if (window.confirm(`Arquivar "${service.name}"? Deixa de aparecer na lista e na marcação, mas o histórico é mantido.`)) {
            router.delete(`/servicos/${service.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Serviços e Preços" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Serviços</h1>
                    <Button asChild>
                        <Link href="/servicos/create">Novo serviço</Link>
                    </Button>
                </div>

                {services.length === 0 ? (
                    <p className="text-sm text-neutral-600">Ainda não há serviços.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-neutral-50 text-neutral-600">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Nome</th>
                                    <th className="px-4 py-2 font-medium">Duração</th>
                                    <th className="px-4 py-2 font-medium">Preço</th>
                                    <th className="px-4 py-2 font-medium">Custo do serviço</th>
                                    <th className="px-4 py-2 font-medium">Margem estimada</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {services.map((service) => (
                                    <tr key={service.id} className="border-b last:border-0">
                                        <td className="px-4 py-2 font-medium">
                                            {service.name} {service.uses_colour_formula && <Badge variant="secondary">Fórmula de cor</Badge>}
                                        </td>
                                        <td className="px-4 py-2">{service.duration_minutes} min</td>
                                        <td className="px-4 py-2">{service.price}</td>
                                        <td className="px-4 py-2">{service.cost}</td>
                                        <td className={`px-4 py-2 ${service.negative_margin ? 'text-red-600' : ''}`}>{service.margin}</td>
                                        <td className="px-4 py-2 text-right">
                                            <Button asChild variant="ghost" size="sm">
                                                <Link href={`/servicos/${service.id}/edit`}>Editar</Link>
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => archive(service)}>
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
