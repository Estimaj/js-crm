import { describe, expect, it } from 'vitest';
import type { Cards, Section, ServiceRow, Vat } from './report-topics';
import {
    categoryCount,
    filterLines,
    filterServices,
    lineCount,
    matchesQuery,
    readReportView,
    reportViewUrl,
    topicHeadline,
    topicLines,
} from './report-topics';

const eur = '\u00A0€';

const sections: Section[] = [
    { key: 'revenue', description: 'Faturação', amount: `100,00${eur}`, percent: 100, rows: [] },
    {
        key: 'fixed',
        description: 'Despesas fixas',
        amount: `40,00${eur}`,
        percent: 40,
        rows: [{ description: 'Renda', amount: `40,00${eur}`, percent: 40 }],
    },
    {
        key: 'variable',
        description: 'Despesas variáveis',
        amount: `20,00${eur}`,
        percent: 20,
        rows: [
            { description: 'Limpeza', amount: `5,00${eur}`, percent: 5 },
            { description: 'Compras de produtos', amount: `15,00${eur}`, percent: 15 },
        ],
    },
    { key: 'other', description: 'Outras despesas', amount: `10,00${eur}`, percent: 10, rows: [] },
    { key: 'profit', description: 'Lucro', amount: `30,00${eur}`, percent: 30, rows: [] },
];

const cards: Cards = {
    revenue: { description: 'Faturação', amount: `100,00${eur}`, percent: 100 },
    expenses: { description: 'Despesas', amount: `70,00${eur}`, percent: 70 },
    profit: { description: 'Lucro', amount: `30,00${eur}`, percent: 30 },
};

const vat: Vat = { sales: `23,00${eur}`, costs: `11,50${eur}`, difference: `11,50${eur}`, payable: true };

const service = (name: string) => ({ name, revenue: `10,00${eur}`, percent: 10, cost: '—', margin: '—' });

const services: ServiceRow[] = [
    { ...service('Cabelo'), services: [service('Corte'), service('Coloração')] },
    { ...service('Unhas'), services: [service('Gel'), service('Manicure')] },
];

describe('topicLines', () => {
    it('splits revenue into the three expense groups and profit, with no revenue row', () => {
        expect(topicLines('faturacao', sections, cards)).toEqual([
            { description: 'Despesas fixas', amount: `40,00${eur}`, percent: 40 },
            { description: 'Despesas variáveis', amount: `20,00${eur}`, percent: 20 },
            { description: 'Outras despesas', amount: `10,00${eur}`, percent: 10 },
            { description: 'Lucro', amount: `30,00${eur}`, percent: 30 },
        ]);
    });

    it('lists an expense group by its own lines', () => {
        expect(topicLines('fixas', sections, cards)).toEqual([{ description: 'Renda', amount: `40,00${eur}`, percent: 40 }]);
        expect(topicLines('variaveis', sections, cards).map((line) => line.description)).toEqual(['Limpeza', 'Compras de produtos']);
        expect(topicLines('outras', sections, cards)).toEqual([]);
    });

    it('shows profit as revenue minus what was paid', () => {
        expect(topicLines('lucro', sections, cards)).toEqual([
            { description: 'Faturação', amount: `100,00${eur}`, percent: 100 },
            { description: 'Despesas pagas e compras', amount: `-70,00${eur}`, percent: 70 },
            { description: 'Lucro', amount: `30,00${eur}`, percent: 30 },
        ]);
    });

    it('gives no sign to expenses of zero', () => {
        const none = { ...cards, expenses: { description: 'Despesas', amount: `0,00${eur}`, percent: 0 } };

        expect(topicLines('lucro', sections, none)[1].amount).toBe(`0,00${eur}`);
    });
});

describe('topicHeadline', () => {
    it('is revenue for Faturação and Serviços, profit for Lucro and the group for an expense topic', () => {
        expect(topicHeadline('faturacao', sections, cards, vat)).toEqual({ amount: `100,00${eur}`, percent: 100 });
        expect(topicHeadline('servicos', sections, cards, vat)).toEqual({ amount: `100,00${eur}`, percent: 100 });
        expect(topicHeadline('lucro', sections, cards, vat)).toEqual({ amount: `30,00${eur}`, percent: 30 });
        expect(topicHeadline('variaveis', sections, cards, vat)).toEqual({ amount: `20,00${eur}`, percent: 20 });
    });

    it('is the VAT difference alone, with no share', () => {
        expect(topicHeadline('iva', sections, cards, vat)).toEqual({ amount: `11,50${eur}` });
    });
});

describe('matchesQuery', () => {
    it('matches a trimmed search anywhere in the label, ignoring case', () => {
        expect(matchesQuery('Renda do espaço', '  RENDA ')).toBe(true);
        expect(matchesQuery('Renda do espaço', 'espa')).toBe(true);
        expect(matchesQuery('Renda do espaço', 'luz')).toBe(false);
    });

    it('matches every label with an empty search', () => {
        expect(matchesQuery('Renda', '')).toBe(true);
        expect(matchesQuery('Renda', '   ')).toBe(true);
    });
});

describe('filterLines', () => {
    it('keeps the lines whose description matches', () => {
        expect(filterLines(topicLines('variaveis', sections, cards), 'compras').map((line) => line.description)).toEqual(['Compras de produtos']);
    });
});

describe('filterServices', () => {
    it('keeps every service of a category whose name matches', () => {
        expect(filterServices(services, 'cabelo')).toEqual([services[0]]);
    });

    it('keeps only the matching services of other categories and drops a category with none', () => {
        expect(filterServices(services, 'gel')).toEqual([{ ...services[1], services: [service('Gel')] }]);
    });

    it('drops every category when nothing matches', () => {
        expect(filterServices(services, 'massagem')).toEqual([]);
    });
});

describe('counts', () => {
    it('counts lines shown out of the total', () => {
        expect(lineCount(2, 5)).toBe('2 de 5 linhas');
        expect(lineCount(1, 1)).toBe('1 de 1 linha');
        expect(lineCount(0, 1)).toBe('0 de 1 linha');
    });

    it('counts categories', () => {
        expect(categoryCount(3)).toBe('3 categorias');
        expect(categoryCount(1)).toBe('1 categoria');
        expect(categoryCount(0)).toBe('0 categorias');
    });
});

describe('readReportView', () => {
    it('reads the topic and each topic search', () => {
        expect(readReportView('?start=2026-11-01&end=2026-11-30&topic=fixas&q[fixas]=renda&q[servicos]=gel')).toEqual({
            topic: 'fixas',
            queries: { fixas: 'renda', servicos: 'gel' },
        });
    });

    it('reads encoded brackets too', () => {
        expect(readReportView('?topic=lucro&q%5Boutras%5D=banco').queries).toEqual({ outras: 'banco' });
    });

    it('falls back to Faturação for a missing or unknown topic', () => {
        expect(readReportView('').topic).toBe('faturacao');
        expect(readReportView('?topic=nope').topic).toBe('faturacao');
    });

    it('ignores empty searches, unknown topics and a search for IVA', () => {
        expect(readReportView('?q[fixas]=%20&q[nope]=x&q[iva]=x').queries).toEqual({});
    });
});

describe('reportViewUrl', () => {
    it('keeps the period and adds the topic and the searches with readable brackets', () => {
        expect(reportViewUrl('/reports?start=2026-11-01&end=2026-11-30', { topic: 'fixas', queries: { fixas: 'renda do', lucro: 'x' } })).toBe(
            '/reports?start=2026-11-01&end=2026-11-30&topic=fixas&q[fixas]=renda%20do&q[lucro]=x',
        );
    });

    it('leaves out the default topic, empty searches and a search for IVA', () => {
        expect(reportViewUrl('/reports', { topic: 'faturacao', queries: { fixas: '  ', iva: 'x' } })).toBe('/reports');
    });

    it('replaces the topic and searches already in the URL', () => {
        expect(reportViewUrl('/reports?topic=fixas&q[fixas]=renda&start=2026-11-01', { topic: 'lucro', queries: {} })).toBe(
            '/reports?start=2026-11-01&topic=lucro',
        );
    });

    it('sets the overrides, as when the period changes', () => {
        expect(
            reportViewUrl(
                '/reports?start=2026-11-01&end=2026-11-30&topic=iva',
                { topic: 'iva', queries: {} },
                { start: '2026-10-01', end: '2026-10-31' },
            ),
        ).toBe('/reports?start=2026-10-01&end=2026-10-31&topic=iva');
    });

    it('round-trips through readReportView', () => {
        const view = { topic: 'servicos' as const, queries: { servicos: 'Coloração & corte', fixas: 'renda' } };

        expect(readReportView(reportViewUrl('/reports', view).split('?')[1])).toEqual(view);
    });
});
