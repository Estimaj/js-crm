import { DateRangePicker } from '@/components/date-range-picker';
import { NumberCard } from '@/components/number-card';
import { PageHeader } from '@/components/page-header';
import { TableCard } from '@/components/table-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type DateRange } from '@/lib/date-range';
import { formatPercent, shareBarWidth } from '@/lib/percent';
import {
    categoryCount,
    filterLines,
    filterServices,
    isLineTopic,
    isSearchable,
    lineCount,
    readReportView,
    REPORT_TOPICS,
    reportViewUrl,
    topicHeadline,
    topicLabel,
    topicLines,
    type Cards,
    type Line,
    type ReportTopic,
    type ReportView,
    type Section,
    type ServiceLine,
    type ServiceRow,
    type Vat,
} from '@/lib/report-topics';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { PiggyBank, Receipt, Search, Wallet } from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Relatórios', href: '/reports' }];

/** How long typing waits before the search is written to the URL. */
const SEARCH_DELAY_MS = 300;

const NOTES: Record<ReportTopic, string | null> = {
    faturacao: 'A faturação divide-se entre despesas e lucro. Só entram marcações realizadas, despesas pagas e compras confirmadas.',
    fixas: 'Só entram as despesas pagas.',
    variaveis: 'Inclui as compras confirmadas de produtos.',
    outras: null,
    lucro: 'Lucro = faturação − despesas pagas − compras confirmadas.',
    servicos: 'Cada categoria é a soma dos seus serviços.',
    iva: 'Valores de referência. Confirme com o seu contabilista antes de os usar em qualquer declaração.',
};

const queryString = (url: string) => url.split('?')[1] ?? '';

export default function Reports({
    range,
    partial,
    cards,
    sections,
    services,
    vat,
}: {
    range: DateRange;
    partial: boolean;
    cards: Cards;
    sections: Section[];
    services: ServiceRow[];
    vat: Vat;
}) {
    // The selected topic and each topic's search live in the URL, so back and forward restore them. The topic is read
    // straight from it. The searches are also kept here while typing, because the URL only catches up after a pause.
    const { url } = usePage();
    const { topic } = readReportView(queryString(url));
    const [queries, setQueries] = useState(() => readReportView(queryString(url)).queries);

    const urlRef = useRef(url); // the URL this page last wrote or saw
    const queriesRef = useRef(queries);
    const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const cancelTimer = () => {
        if (timerRef.current !== null) {
            clearTimeout(timerRef.current);
            timerRef.current = null;
        }
    };

    // A URL this page did not write (back, forward, a new period): its searches replace the ones in the boxes.
    useEffect(() => {
        if (url === urlRef.current) {
            return;
        }

        urlRef.current = url;
        cancelTimer();
        queriesRef.current = readReportView(queryString(url)).queries;
        setQueries(queriesRef.current);
    }, [url]);

    useEffect(() => cancelTimer, []);

    const write = (view: ReportView, replace: boolean) => {
        const next = reportViewUrl(urlRef.current, view);

        if (next === urlRef.current) {
            return;
        }

        urlRef.current = next;
        // Client-side visits: the figures do not depend on the topic or the search, so the server is not asked again.
        const visit = { url: next, preserveState: true, preserveScroll: true };

        if (replace) {
            router.replace(visit);
        } else {
            router.push(visit);
        }
    };

    // Writes a search still waiting on its pause, so the history entry being left holds it.
    const flushSearch = () => {
        if (timerRef.current !== null) {
            cancelTimer();
            write({ topic, queries: queriesRef.current }, true);
        }
    };

    const pickTopic = (next: ReportTopic) => {
        if (next !== topic) {
            flushSearch();
            write({ topic: next, queries: queriesRef.current }, false);
        }
    };

    const search = (value: string) => {
        queriesRef.current = { ...queriesRef.current, [topic]: value };
        setQueries(queriesRef.current);
        cancelTimer();
        timerRef.current = setTimeout(() => {
            timerRef.current = null;
            write({ topic, queries: queriesRef.current }, true);
        }, SEARCH_DELAY_MS);
    };

    const pickPeriod = (next: DateRange) => {
        cancelTimer();
        const target = reportViewUrl(urlRef.current, { topic, queries: queriesRef.current }, { start: next.from, end: next.to });
        router.get(target, {}, { preserveScroll: true, preserveState: true });
    };

    const query = queries[topic] ?? '';
    const headline = topicHeadline(topic, sections, cards, vat);
    const note = NOTES[topic];

    let total = 0;
    let count = '';
    let body;

    if (isLineTopic(topic)) {
        const lines = topicLines(topic, sections, cards);
        const shown = filterLines(lines, query);
        total = lines.length;
        count = lineCount(shown.length, total);
        body = <LineTable lines={shown} empty={total === 0 ? 'Sem despesas neste período.' : 'Sem linhas para esta pesquisa.'} />;
    } else if (topic === 'servicos') {
        const shown = filterServices(services, query);
        total = services.length;
        count = categoryCount(shown.length);
        body = <ServiceTable rows={shown} empty={total === 0 ? 'Sem visitas concluídas neste período.' : 'Sem linhas para esta pesquisa.'} />;
    } else {
        body = <VatTable vat={vat} />;
    }

    const searchable = isSearchable(topic) && total > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Relatórios" />

            <PageHeader label="Negócio" title="Relatórios" subtitle="O balanço do período, com o peso de cada linha na faturação.">
                {partial && <span className="rounded bg-[#f4eee8] px-2 py-1 text-xs font-semibold text-[#7b5f46]">parcial</span>}
                <DateRangePicker value={range} onChange={pickPeriod} />
            </PageHeader>

            <div className="grid gap-4 sm:grid-cols-3">
                <NumberCard icon={Wallet} label="Faturação" value={cards.revenue.amount} />
                <NumberCard icon={Receipt} label="Despesas" value={cards.expenses.amount} footer={shareFooter(cards.expenses.percent)} />
                <NumberCard icon={PiggyBank} label="Lucro" value={cards.profit.amount} footer={shareFooter(cards.profit.percent)} />
            </div>

            <div className="mt-6 flex flex-col gap-4 sm:flex-row sm:items-start">
                <TopicList selected={topic} onPick={pickTopic} />

                <section className="min-w-0 flex-1" data-topic={topic}>
                    <TableCard
                        scrollable
                        header={
                            <div className="border-b border-[#f1eeea] px-4 pt-5 pb-4">
                                <div className="text-muted-foreground text-[11px] font-bold tracking-[0.1em] uppercase">Linha selecionada</div>
                                <h2 className="mt-1.5 font-serif text-[26px] leading-tight font-normal text-[#3c3029]">{topicLabel(topic)}</h2>
                                <div className="text-muted-foreground mt-1.5 text-sm tabular-nums">
                                    {headline.percent === undefined ? headline.amount : `${headline.amount} · ${formatPercent(headline.percent)}`}
                                </div>
                                {searchable && (
                                    <div className="mt-3.5 flex flex-wrap items-center gap-x-3 gap-y-2">
                                        <div className="relative w-full sm:w-[300px]">
                                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                                            <Input
                                                type="search"
                                                aria-label="Pesquisar nesta linha"
                                                placeholder="Pesquisar nesta linha…"
                                                value={query}
                                                onChange={(event) => search(event.target.value)}
                                                className="pl-8"
                                            />
                                        </div>
                                        <span className="text-muted-foreground text-xs" aria-live="polite">
                                            {count}
                                        </span>
                                    </div>
                                )}
                            </div>
                        }
                        footer={note && <p className="text-muted-foreground border-t border-[#f1eeea] px-4 py-3 text-xs leading-relaxed">{note}</p>}
                    >
                        {body}
                    </TableCard>
                </section>
            </div>
        </AppLayout>
    );
}

/** "40,2% da faturação" under a number card, or "—" when revenue is zero. */
function shareFooter(percent: number | null): string {
    return percent === null ? '—' : `${formatPercent(percent)} da faturação`;
}

/** The seven topics: a column of buttons from sm up, a row that scrolls sideways on a phone. */
function TopicList({ selected, onPick }: { selected: ReportTopic; onPick: (topic: ReportTopic) => void }) {
    const stripRef = useRef<HTMLDivElement>(null);
    const firstRef = useRef(true);

    // On a phone the row scrolls sideways: bring the selected topic fully into view, after a tap and when a link
    // opens on a topic further along. Only the row scrolls, never the page. From sm up the column does not scroll.
    useEffect(() => {
        const strip = stripRef.current;
        const button = strip?.querySelector<HTMLElement>('[aria-pressed="true"]');
        const first = firstRef.current;
        firstRef.current = false;

        if (!strip || !button || strip.scrollWidth <= strip.clientWidth) {
            return;
        }

        const room = strip.getBoundingClientRect();
        const box = button.getBoundingClientRect();
        const gap = 8;
        const shift = box.left < room.left ? box.left - room.left - gap : box.right > room.right ? box.right - room.right + gap : 0;

        if (shift !== 0) {
            const still = first || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            strip.scrollBy({ left: shift, behavior: still ? 'auto' : 'smooth' });
        }
    }, [selected]);

    return (
        <nav
            aria-label="Linhas do relatório"
            className="bg-card min-w-0 rounded-[10px] border border-[#ece7e1] p-2 shadow-[0_2px_6px_rgba(55,35,21,0.02)] sm:w-60 sm:shrink-0 sm:p-3"
        >
            <div className="text-muted-foreground hidden px-2.5 pt-1.5 pb-2.5 text-[11px] font-bold tracking-[0.1em] uppercase sm:block">Linhas</div>
            {/* p-1 with -m-1 leaves room for the buttons' focus ring, which a scrolling box would otherwise clip. */}
            <div
                ref={stripRef}
                className="-m-1 flex gap-1.5 overflow-x-auto p-1 sm:flex-col sm:gap-0.5 sm:overflow-visible"
                data-scroll="intentional"
            >
                {REPORT_TOPICS.map(({ key, label }) => {
                    const on = key === selected;

                    return (
                        <Button
                            key={key}
                            type="button"
                            variant="ghost"
                            aria-pressed={on}
                            onClick={() => onPick(key)}
                            className={cn(
                                'h-11 shrink-0 justify-start rounded-lg px-3 text-sm sm:w-full',
                                on ? 'bg-[#f4f1ed] font-semibold text-[#3c3029] hover:bg-[#f4f1ed]' : 'font-medium text-[#6f655d]',
                            )}
                        >
                            {label}
                        </Button>
                    );
                })}
            </div>
        </nav>
    );
}

/** A share of revenue: a bar that fills as much of its track as the printed percent says, then the number. */
function Share({ percent }: { percent: number | null }) {
    const width = shareBarWidth(percent);

    return (
        <div className="flex items-center justify-end gap-2.5">
            {width !== null && (
                <span aria-hidden className="block h-1 w-16 shrink-0 overflow-hidden rounded-full bg-[#f1ede8]">
                    <span className="block h-full rounded-full bg-[#9a7b64]" style={{ width: `${width}%` }} />
                </span>
            )}
            <span className="min-w-[3.25rem] text-right tabular-nums">{formatPercent(percent)}</span>
        </div>
    );
}

function LineTable({ lines, empty }: { lines: Line[]; empty: string }) {
    return (
        <table>
            <thead>
                <tr>
                    <th className="text-left">Linha</th>
                    <th className="text-right">Valor</th>
                    <th className="text-right">% da faturação</th>
                </tr>
            </thead>
            <tbody>
                {lines.length === 0 && (
                    <tr>
                        <td colSpan={3} className="text-muted-foreground text-left">
                            {empty}
                        </td>
                    </tr>
                )}
                {lines.map((line) => (
                    <tr key={line.description}>
                        <td className="text-left">{line.description}</td>
                        <td className="text-right tabular-nums">{line.amount}</td>
                        <td className="text-right">
                            <Share percent={line.percent} />
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function ServiceTable({ rows, empty }: { rows: ServiceRow[]; empty: string }) {
    return (
        <table>
            <thead>
                <tr>
                    <th className="text-left">Serviço</th>
                    <th className="text-right">Faturação</th>
                    <th className="hidden text-right sm:table-cell">% da faturação</th>
                    {/* The long headers and service names may wrap, so all five columns fit beside the topic list at 1280 px. */}
                    <th className="hidden text-right whitespace-normal sm:table-cell">Custo da visita</th>
                    <th className="hidden text-right whitespace-normal sm:table-cell">Margem da visita</th>
                </tr>
            </thead>
            <tbody>
                {rows.length === 0 && (
                    <tr>
                        <td colSpan={5} className="text-muted-foreground text-left">
                            {empty}
                        </td>
                    </tr>
                )}
                {rows.map((row, index) => (
                    <Fragment key={index}>
                        <ServiceTableRow line={row} strong />
                        {row.services.map((service, serviceIndex) => (
                            <ServiceTableRow key={serviceIndex} line={service} />
                        ))}
                    </Fragment>
                ))}
            </tbody>
        </table>
    );
}

function ServiceTableRow({ line, strong = false }: { line: ServiceLine; strong?: boolean }) {
    const Name = strong ? 'strong' : 'span';

    return (
        <tr>
            <td className={cn('min-w-40 text-left whitespace-normal', !strong && '!pl-8')}>
                <Name>{line.name}</Name>
                {(line.revenue !== '—' || line.cost !== '—') && (
                    <span className="text-muted-foreground block text-xs whitespace-normal sm:hidden">
                        {formatPercent(line.percent)} · Custo {line.cost} · Margem {line.margin}
                    </span>
                )}
            </td>
            <td className="text-right tabular-nums">{strong ? <strong>{line.revenue}</strong> : line.revenue}</td>
            <td className="hidden text-right sm:table-cell">
                <Share percent={line.percent} />
            </td>
            <td className="hidden text-right tabular-nums sm:table-cell">{line.cost}</td>
            <td className="hidden text-right tabular-nums sm:table-cell">{line.margin}</td>
        </tr>
    );
}

function VatTable({ vat }: { vat: Vat }) {
    return (
        <table>
            <thead>
                <tr>
                    <th className="text-left">Linha</th>
                    <th className="text-right">Valor</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td className="text-left">IVA nas vendas</td>
                    <td className="text-right tabular-nums">{vat.sales}</td>
                </tr>
                <tr>
                    <td className="text-left">IVA nas despesas e compras</td>
                    <td className="text-right tabular-nums">{vat.costs}</td>
                </tr>
                <tr data-section="vat-total">
                    <td className="text-left">
                        <strong>Diferença</strong>
                        {vat.payable && <span className="ml-2 rounded bg-[#f4eee8] px-2 py-0.5 text-xs font-semibold text-[#7b5f46]">a pagar</span>}
                    </td>
                    <td className="text-right tabular-nums">
                        <strong>{vat.difference}</strong>
                    </td>
                </tr>
            </tbody>
        </table>
    );
}
