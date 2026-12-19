// The Reports page shows one topic at a time: a list of topics on the left and the selected topic's table on the right.
// This file holds what the page needs that is not drawing: the topics, the rows of each, the search, and how the
// selected topic and each topic's search are kept in the URL so the browser's back and forward restore them.

/** A row of the balance as the server sends it: the amount formatted, the share of revenue as a number. */
export type Line = { description: string; amount: string; percent: number | null };
export type Section = Line & { key: string; rows: Line[] };
export type ServiceLine = { name: string; revenue: string; percent: number | null; cost: string; margin: string };
export type ServiceRow = ServiceLine & { services: ServiceLine[] };
export type Cards = { revenue: Line; expenses: Line; profit: Line };
export type Vat = { sales: string; costs: string; difference: string; payable: boolean };

export const REPORT_TOPICS = [
    { key: 'faturacao', label: 'Faturação' },
    { key: 'fixas', label: 'Despesas fixas' },
    { key: 'variaveis', label: 'Despesas variáveis' },
    { key: 'outras', label: 'Outras despesas' },
    { key: 'lucro', label: 'Lucro' },
    { key: 'servicos', label: 'Serviços' },
    { key: 'iva', label: 'IVA (referência)' },
] as const;

export type ReportTopic = (typeof REPORT_TOPICS)[number]['key'];

/** The topics whose table is a list of balance lines, with the Linha, Valor and % columns. */
export type LineTopic = Exclude<ReportTopic, 'servicos' | 'iva'>;

export const DEFAULT_TOPIC: ReportTopic = 'faturacao';

export function isReportTopic(value: unknown): value is ReportTopic {
    return REPORT_TOPICS.some((topic) => topic.key === value);
}

export function isLineTopic(topic: ReportTopic): topic is LineTopic {
    return topic !== 'servicos' && topic !== 'iva';
}

/** Whether a topic has a search box. IVA has three fixed lines and none. */
export function isSearchable(topic: ReportTopic): boolean {
    return topic !== 'iva';
}

export function topicLabel(topic: ReportTopic): string {
    return REPORT_TOPICS.find((entry) => entry.key === topic)!.label;
}

const GROUP_SECTION: Record<'fixas' | 'variaveis' | 'outras', string> = { fixas: 'fixed', variaveis: 'variable', outras: 'other' };

function section(sections: Section[], key: string): Section | undefined {
    return sections.find((entry) => entry.key === key);
}

/** An amount shown as taken away: "70,00 €" becomes "-70,00 €". Zero gets no sign. */
function subtracted(amount: string): string {
    if (amount.startsWith('-')) {
        return amount.slice(1);
    }

    return /^0,00\D/.test(amount) ? amount : `-${amount}`;
}

/**
 * The rows of a line topic. Faturação splits revenue into the three expense groups and profit; each expense group
 * lists its own lines; Lucro is revenue, minus what was paid, equals profit. No topic repeats its total as a row:
 * the total is in the topic's headline.
 */
export function topicLines(topic: LineTopic, sections: Section[], cards: Cards): Line[] {
    switch (topic) {
        case 'faturacao':
            return sections.filter((entry) => entry.key !== 'revenue').map(({ description, amount, percent }) => ({ description, amount, percent }));
        case 'lucro':
            return [
                { ...cards.revenue, description: 'Faturação' },
                { ...cards.expenses, description: 'Despesas pagas e compras', amount: subtracted(cards.expenses.amount) },
                { ...cards.profit, description: 'Lucro' },
            ];
        default:
            return section(sections, GROUP_SECTION[topic])?.rows ?? [];
    }
}

/** The figure under a topic's title. IVA shows its difference alone, with no share: VAT is for reference only. */
export function topicHeadline(topic: ReportTopic, sections: Section[], cards: Cards, vat: Vat): { amount: string; percent?: number | null } {
    switch (topic) {
        case 'faturacao':
        case 'servicos':
            return { amount: cards.revenue.amount, percent: cards.revenue.percent };
        case 'lucro':
            return { amount: cards.profit.amount, percent: cards.profit.percent };
        case 'iva':
            return { amount: vat.difference };
        default: {
            const group = section(sections, GROUP_SECTION[topic]);

            return { amount: group?.amount ?? '', percent: group?.percent ?? null };
        }
    }
}

/** Whether a row's label matches a search: the search, trimmed, appears anywhere in it, ignoring case. An empty search matches every row. */
export function matchesQuery(label: string, query: string): boolean {
    const needle = query.trim().toLowerCase();

    return needle === '' || label.toLowerCase().includes(needle);
}

export function filterLines(lines: Line[], query: string): Line[] {
    return lines.filter((line) => matchesQuery(line.description, query));
}

/**
 * The categories and services a search leaves. A category whose name matches keeps all its services. Otherwise it
 * keeps only the services that match, and a category with none is left out.
 */
export function filterServices(rows: ServiceRow[], query: string): ServiceRow[] {
    return rows.flatMap((row) => {
        if (matchesQuery(row.name, query)) {
            return [row];
        }

        const services = row.services.filter((service) => matchesQuery(service.name, query));

        return services.length === 0 ? [] : [{ ...row, services }];
    });
}

/** "3 de 5 linhas", or "1 de 1 linha". */
export function lineCount(shown: number, total: number): string {
    return `${shown} de ${total} ${total === 1 ? 'linha' : 'linhas'}`;
}

/** "2 categorias", or "1 categoria". */
export function categoryCount(count: number): string {
    return `${count} ${count === 1 ? 'categoria' : 'categorias'}`;
}

/** What the URL holds besides the period: the selected topic and each topic's search. */
export type ReportView = { topic: ReportTopic; queries: Partial<Record<ReportTopic, string>> };

const queryKey = (topic: ReportTopic) => `q[${topic}]`;

const isViewKey = (key: string) => key === 'topic' || /^q\[[^\]]*\]$/.test(key);

/** Reads the topic and the searches from a URL's query string. An unknown topic is the default one. */
export function readReportView(search: string): ReportView {
    const params = new URLSearchParams(search);
    const topic = params.get('topic');
    const queries: ReportView['queries'] = {};

    for (const { key } of REPORT_TOPICS) {
        const query = params.get(queryKey(key));

        if (isSearchable(key) && query !== null && query.trim() !== '') {
            queries[key] = query;
        }
    }

    return { topic: isReportTopic(topic) ? topic : DEFAULT_TOPIC, queries };
}

/** A query-string key with its brackets left readable: q[fixas] rather than q%5Bfixas%5D. */
const encodeKey = (key: string) => encodeURIComponent(key).replace(/%5B/gi, '[').replace(/%5D/gi, ']');

/**
 * The URL for a view of the page: every other parameter of the URL (the period) is kept as it is, then the topic
 * and the searches are added. The default topic and empty searches are left out, so the plain page has a plain URL.
 */
export function reportViewUrl(url: string, view: ReportView, overrides: Record<string, string> = {}): string {
    const [path, search = ''] = url.split('?');
    const params = new URLSearchParams(search);

    for (const [key, value] of Object.entries(overrides)) {
        params.set(key, value);
    }

    const pairs = [...params.entries()].filter(([key]) => !isViewKey(key));

    if (view.topic !== DEFAULT_TOPIC) {
        pairs.push(['topic', view.topic]);
    }

    for (const { key } of REPORT_TOPICS) {
        const query = view.queries[key];

        if (isSearchable(key) && query !== undefined && query.trim() !== '') {
            pairs.push([queryKey(key), query]);
        }
    }

    const query = pairs.map(([key, value]) => `${encodeKey(key)}=${encodeURIComponent(value)}`).join('&');

    return query === '' ? path : `${path}?${query}`;
}
