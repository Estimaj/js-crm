import { ChangePill, NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { Panel } from '@/components/panel';
import { StatusPill, type PillStatus } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarCheck, Package, PiggyBank, Plus, Receipt, TrendingUp, UserPlus, Wallet } from 'lucide-react';

interface AppointmentRow {
    id: number;
    time: string;
    client_id: number;
    client_name: string;
    service_name: string;
    status: string;
}

interface LowStockProduct {
    id: number;
    name: string;
    stock: string;
    minimum_quantity: string;
}

interface Props {
    date_label: string;
    greeting: string;
    first_name: string;
    today: AppointmentRow[];
    today_date: string;
    today_pending: number;
    revenue: { today: string; today_change: number | null; month: string; month_change: number | null };
    margin: { amount: string; percent: number | null };
    finance: {
        days: { label: string; revenue: number; expenses: number }[];
        month_revenue: string;
        change: number | null;
    };
    low_stock: LowStockProduct[];
    obligations: UpcomingObligation[];
}

interface UpcomingObligation {
    id: number;
    type: string;
    description: string;
    due_date: string;
    amount: string;
    tone: 'danger' | 'warning' | 'neutral';
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Painel',
        href: '/dashboard',
    },
];

/** The two bar colours of the Visão financeira chart: the theme's --chart-1 and --chart-2. */
const REVENUE_COLOUR = 'bg-chart-1';
const EXPENSES_COLOUR = 'bg-chart-2';

const LINE_COLOURS: Record<string, string> = {
    pending: 'bg-amber',
    confirmed: 'bg-mocha',
    completed: 'bg-sage',
};

function QuickLink({ href, icon: Icon, children }: { href: string; icon: typeof Plus; children: string }) {
    return (
        <Link href={href} className="inline-flex items-center gap-1.5 text-sm font-medium text-[#765b48] hover:text-[#493830]">
            <Icon className="size-4" />
            {children}
        </Link>
    );
}

function FinanceChart({ days }: { days: Props['finance']['days'] }) {
    const max = Math.max(1, ...days.flatMap((day) => [day.revenue, day.expenses]));

    return (
        <div className="relative mt-3 h-[150px]">
            <div className="absolute inset-x-0 top-0 bottom-5 flex flex-col justify-between" aria-hidden>
                {[0, 1, 2, 3].map((line) => (
                    <i key={line} className="w-full border-t border-dashed border-[#eeeae5]" />
                ))}
            </div>
            <div className="absolute inset-0 flex justify-around">
                {days.map((day) => (
                    <div key={day.label} className="flex w-[12%] flex-col items-center justify-end gap-1.5">
                        <div className="flex h-[calc(100%-20px)] w-full items-end justify-center gap-[3px]">
                            <i
                                className={`${REVENUE_COLOUR} w-2.5 max-w-[42%] rounded-t-[3px]`}
                                style={{ height: `${(day.revenue / max) * 100}%` }}
                                title={`Faturação: ${(day.revenue / 1000).toLocaleString('pt-PT', { style: 'currency', currency: 'EUR' })}`}
                            />
                            <i
                                className={`${EXPENSES_COLOUR} w-2.5 max-w-[42%] rounded-t-[3px]`}
                                style={{ height: `${(day.expenses / max) * 100}%` }}
                                title={`Despesas: ${(day.expenses / 1000).toLocaleString('pt-PT', { style: 'currency', currency: 'EUR' })}`}
                            />
                        </div>
                        <span className="text-muted-foreground text-[11px]">{day.label}</span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export default function Dashboard({
    date_label,
    greeting,
    first_name,
    today,
    today_date,
    today_pending,
    revenue,
    margin,
    finance,
    low_stock,
    obligations,
}: Props) {
    const { pendingCount } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Painel" />

            <PageHeader label={date_label} title={`${greeting}, ${first_name}`} subtitle="Aqui está o resumo do salão hoje.">
                <Button asChild>
                    <Link href="/appointments?new=1">
                        <Plus /> Nova marcação
                    </Link>
                </Button>
            </PageHeader>

            <div className="mb-6 flex flex-wrap items-center gap-x-5 gap-y-2">
                <span className="text-muted-foreground text-xs font-bold tracking-[0.1em] uppercase">Acesso rápido</span>
                <QuickLink href="/clients/create" icon={UserPlus}>
                    Adicionar cliente
                </QuickLink>
                <QuickLink href="/purchases/create" icon={Receipt}>
                    Registar despesa
                </QuickLink>
            </div>

            <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <NumberCard icon={Wallet} label="Faturação hoje" value={revenue.today} change={revenue.today_change} footer="vs. ontem" />
                <NumberCard
                    icon={TrendingUp}
                    label="Faturação do mês"
                    value={revenue.month}
                    change={revenue.month_change}
                    footer="vs. mês anterior"
                />
                <NumberCard
                    icon={PiggyBank}
                    label="Margem estimada do mês"
                    value={margin.amount}
                    footer={margin.percent === null ? '—' : `${margin.percent}% da faturação`}
                />
                <div className="bg-card flex min-h-[126px] flex-col rounded-[10px] border border-[#ece7e1] p-4 shadow-[0_2px_6px_rgba(55,35,21,0.02)]">
                    <div className="mb-3 flex items-center justify-between">
                        <span className="grid size-[30px] place-items-center rounded-lg border border-[#eee8e1] bg-[#f8f5f1] text-[#796250]">
                            <CalendarCheck className="size-4" />
                        </span>
                        <StatusPill status="pending">{`${pendingCount} pendentes`}</StatusPill>
                    </div>
                    <span className="text-muted-foreground text-xs">Marcações hoje</span>
                    <span className="mt-1 text-[24px] font-semibold tracking-[-0.02em] text-[#40332b]">{today.length}</span>
                    {today_pending > 0 && <span className="text-muted-foreground mt-1.5 text-xs">{`${today_pending} por confirmar`}</span>}
                </div>
            </div>

            <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Panel title="Visão financeira" subtitle="Faturação e despesas desta semana">
                    <FinanceChart days={finance.days} />
                    <div className="mt-3 flex flex-wrap items-center gap-4 text-xs">
                        <span className="text-muted-foreground inline-flex items-center gap-1.5">
                            <i className={`${REVENUE_COLOUR} size-2 rounded-sm`} /> Faturação
                        </span>
                        <span className="text-muted-foreground inline-flex items-center gap-1.5">
                            <i className={`${EXPENSES_COLOUR} size-2 rounded-sm`} /> Despesas
                        </span>
                        <strong className="ml-auto text-[15px] font-semibold text-[#57463a]">
                            {finance.month_revenue} <small className="text-muted-foreground text-[11px] font-normal">este mês</small>
                        </strong>
                    </div>
                    <div className="text-muted-foreground mt-3 flex items-center gap-1.5 border-t border-[#f0ece8] pt-3 text-xs">
                        <ChangePill change={finance.change} /> Faturação vs. semana passada
                    </div>
                </Panel>

                <Panel
                    title="Agenda de hoje"
                    subtitle={`${today.length} marcações no total`}
                    href={`/appointments?view=day&date=${today_date}`}
                    linkLabel="Ver agenda"
                >
                    {today.length === 0 ? (
                        <p className="text-muted-foreground py-2 text-sm">Sem marcações para hoje.</p>
                    ) : (
                        <ul className="divide-y divide-[#f0ece8]">
                            {today.map((row) => (
                                <li key={row.id} className="flex items-center gap-3 py-2.5 text-sm">
                                    <span className="w-11 shrink-0 font-semibold text-[#57463a]">{row.time}</span>
                                    <span className={`h-8 w-[3px] shrink-0 rounded-full ${LINE_COLOURS[row.status] ?? 'bg-stone'}`} aria-hidden />
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/clients/${row.client_id}`} className="block truncate font-medium hover:underline">
                                            {row.client_name}
                                        </Link>
                                        <span className="text-muted-foreground block truncate text-xs">{row.service_name}</span>
                                    </div>
                                    <StatusPill status={row.status as PillStatus} />
                                </li>
                            ))}
                        </ul>
                    )}
                    <Link
                        href="/appointments?new=1"
                        className="text-muted-foreground mt-3 flex items-center justify-center gap-1.5 rounded-lg border border-dashed border-[#e0d8cf] py-2 text-xs font-semibold hover:text-[#493830]"
                    >
                        <Plus className="size-3.5" /> Adicionar marcação
                    </Link>
                </Panel>
            </div>

            <div className="mb-4">
                <Panel
                    title="Próximas obrigações"
                    subtitle="Por tratar, em atraso ou a vencer em um mês"
                    href="/obligations"
                    linkLabel="Ver obrigações"
                >
                    {obligations.length === 0 ? (
                        <p className="text-muted-foreground py-2 text-sm">Sem obrigações por tratar.</p>
                    ) : (
                        <ul className="divide-y divide-[#f0ece8]">
                            {obligations.map((obligation) => (
                                <li key={obligation.id} className="flex items-center gap-3 py-2.5 text-sm">
                                    <StatusPill status={obligation.tone}>{obligation.type}</StatusPill>
                                    <span className="min-w-0 flex-1 truncate font-medium">{obligation.description}</span>
                                    <span
                                        className={
                                            obligation.tone === 'danger' ? 'text-destructive text-xs font-semibold' : 'text-muted-foreground text-xs'
                                        }
                                    >
                                        {obligation.due_date}
                                    </span>
                                    <span className="w-24 shrink-0 text-right text-xs">{obligation.amount}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <Panel title="Stock a acompanhar" subtitle="Produtos abaixo do mínimo" href="/products" linkLabel="Gerir inventário">
                {low_stock.length === 0 ? (
                    <p className="text-muted-foreground py-2 text-sm">Nenhum produto abaixo do mínimo.</p>
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {low_stock.map((product) => (
                            <li key={product.id} className="flex items-center gap-3 rounded-lg border border-[#f0ece8] p-3">
                                <span className="grid size-9 shrink-0 place-items-center rounded-lg border border-[#eee8e1] bg-[#f8f5f1] text-[#796250]">
                                    <Package className="size-4" />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <Link href={`/products/${product.id}`} className="block truncate text-sm font-medium hover:underline">
                                        {product.name}
                                    </Link>
                                    <span className="text-muted-foreground text-xs">mín. {product.minimum_quantity}</span>
                                </div>
                                <StatusPill status="below_minimum">{product.stock}</StatusPill>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </AppLayout>
    );
}
