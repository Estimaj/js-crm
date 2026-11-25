import { DateRangePicker } from '@/components/date-range-picker';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { type DateRange } from '@/lib/date-range';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { HandCoins, PiggyBank, Receipt, TrendingUp, Wallet } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Financeiro', href: '/financeiro' }];

type Cards = {
    revenue: string;
    expenses: string;
    profit: string;
    expected_balance: string;
    payments_received: string;
};

export default function Financeiro({ range, cards }: { range: DateRange; cards: Cards }) {
    const pick = (next: DateRange) => {
        router.get('/financeiro', { start: next.from, end: next.to }, { preserveScroll: true, preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Financeiro" />

            <PageHeader label="Negócio" title="Financeiro" subtitle="Os números do período: o que entrou, o que saiu e o que fica.">
                <DateRangePicker value={range} onChange={pick} />
            </PageHeader>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <NumberCard icon={Wallet} label="Faturação" value={cards.revenue} />
                <NumberCard icon={Receipt} label="Despesas" value={cards.expenses} />
                <NumberCard icon={PiggyBank} label="Lucro" value={cards.profit} />
                <NumberCard icon={TrendingUp} label="Saldo estimado" value={cards.expected_balance} />
                <NumberCard icon={HandCoins} label="Pagamentos recebidos" value={cards.payments_received} />
            </div>
        </AppLayout>
    );
}
