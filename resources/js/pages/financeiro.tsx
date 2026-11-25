import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { HandCoins, PiggyBank, Receipt, TrendingUp, Wallet } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Financeiro', href: '/financeiro' }];

type Cards = {
    revenue: string;
    expenses: string;
    profit: string;
    expected_balance: string;
    payments_received: string;
};

export default function Financeiro({ cards }: { range: { from: string; to: string }; cards: Cards }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Financeiro" />

            <PageHeader label="Negócio" title="Financeiro" subtitle="Os números do mês: o que entrou, o que saiu e o que fica." />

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
