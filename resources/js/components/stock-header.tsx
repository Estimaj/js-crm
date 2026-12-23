import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Package, ShoppingCart, TriangleAlert } from 'lucide-react';

export interface StockSummaryData {
    products: number;
    below_minimum: number;
    purchases_this_month: string;
}

const tabs = [
    { href: '/products', label: 'Produtos' },
    { href: '/purchases', label: 'Compras' },
];

/** The top of Stock e material: header, the three summary cards and the Produtos | Compras tabs. */
export function StockHeader({ summary, active }: { summary: StockSummaryData; active: '/products' | '/purchases' }) {
    return (
        <>
            <PageHeader label="Inventário e consumíveis" title="Stock e material" subtitle="Compras, quantidades e stock mínimo por produto.">
                <Button asChild variant="outline">
                    <Link href="/products/create">Novo produto</Link>
                </Button>
                <Button asChild>
                    <Link href="/purchases/create">Registar compra</Link>
                </Button>
            </PageHeader>

            <div className="mb-6 grid gap-4 sm:grid-cols-3">
                <NumberCard icon={Package} label="Produtos" value={String(summary.products)} />
                <NumberCard icon={TriangleAlert} label="Abaixo do mínimo" value={String(summary.below_minimum)} footer="reposição recomendada" />
                <NumberCard icon={ShoppingCart} label="Compras este mês" value={summary.purchases_this_month} />
            </div>

            <nav aria-label="Stock e material" className="mb-4 flex gap-1 border-b border-[#ece7e1]">
                {tabs.map((tab) => (
                    <Link
                        key={tab.href}
                        href={tab.href}
                        aria-current={tab.href === active ? 'page' : undefined}
                        className={cn(
                            '-mb-px border-b-2 border-transparent px-4 py-2 text-sm text-[#7a6f66] hover:text-[#493830]',
                            tab.href === active && 'border-[#7a5438] font-semibold text-[#493830]',
                        )}
                    >
                        {tab.label}
                    </Link>
                ))}
            </nav>
        </>
    );
}
