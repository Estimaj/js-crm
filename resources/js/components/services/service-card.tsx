import InputError from '@/components/input-error';
import { RowMenu } from '@/components/table-card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Clock, Droplet, Sparkles } from 'lucide-react';

export interface ServiceRow {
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

/**
 * One Service on the Serviços e Preços page. The top band takes its category's colours, which arrive
 * at run time, so they are set as inline styles. The icon and the menu button draw in the band's text colour.
 */
export function ServiceCard({ service, onArchive, error }: { service: ServiceRow; onArchive: (service: ServiceRow) => void; error?: string }) {
    return (
        <li className="bg-card overflow-hidden rounded-[10px] border border-[#ece7e1] shadow-[0_2px_6px_rgba(55,35,21,0.02)]">
            <div
                data-testid="service-band"
                className="flex h-20 items-start justify-between p-3"
                style={{ backgroundColor: service.category_background, color: service.category_text }}
            >
                <div className="flex items-center gap-2">
                    <Sparkles aria-hidden className="size-5" />
                    {service.uses_colour_formula && (
                        <span role="img" aria-label="Fórmula de cor" className="flex">
                            <Droplet aria-hidden className="size-5" />
                        </span>
                    )}
                </div>
                <RowMenu label={`Ações de ${service.name}`}>
                    <DropdownMenuItem asChild>
                        <Link href={`/services/${service.id}/edit`}>Editar</Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => onArchive(service)}>Arquivar</DropdownMenuItem>
                </RowMenu>
            </div>

            <div className="p-4">
                <div className="text-muted-foreground mb-1 text-[11px] font-bold tracking-[0.08em] uppercase">{service.category_name}</div>
                <h2 className="font-serif text-xl text-[#3c3029]">{service.name}</h2>
                <InputError message={error} className="mt-1" />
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
    );
}
