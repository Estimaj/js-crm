import { describe, expect, it } from 'vitest';
import { formatRange, parseIso, quickPicks, toIso, todayIso } from './date-range';

function pick(key: string, today: string) {
    const found = quickPicks.find((quickPick) => quickPick.key === key);

    if (!found) {
        throw new Error(`No quick pick with key ${key}`);
    }

    return found.range(today);
}

describe('quickPicks', () => {
    it('lists the six picks with their Portuguese labels', () => {
        expect(quickPicks.map((quickPick) => quickPick.label)).toEqual([
            'Este mês',
            'Mês passado',
            'Este trimestre',
            'Trimestre passado',
            'Este ano',
            'Ano passado',
        ]);
    });

    describe('Este mês', () => {
        it('ends on 29 February in a leap year', () => {
            expect(pick('this-month', '2028-02-10')).toEqual({ from: '2028-02-01', to: '2028-02-29' });
        });

        it('ends on 28 February in a non-leap year', () => {
            expect(pick('this-month', '2027-02-10')).toEqual({ from: '2027-02-01', to: '2027-02-28' });
        });

        it('ends on the 31st in a long month', () => {
            expect(pick('this-month', '2026-07-15')).toEqual({ from: '2026-07-01', to: '2026-07-31' });
        });
    });

    describe('Mês passado', () => {
        it('is December of the previous year when today is in January', () => {
            expect(pick('last-month', '2026-01-15')).toEqual({ from: '2025-12-01', to: '2025-12-31' });
        });

        it('is the month before inside the same year', () => {
            expect(pick('last-month', '2026-11-23')).toEqual({ from: '2026-10-01', to: '2026-10-31' });
        });
    });

    describe('Este trimestre', () => {
        it('is October to December when today is in December', () => {
            expect(pick('this-quarter', '2026-12-31')).toEqual({ from: '2026-10-01', to: '2026-12-31' });
        });

        it('is January to March when today is in January', () => {
            expect(pick('this-quarter', '2026-01-01')).toEqual({ from: '2026-01-01', to: '2026-03-31' });
        });
    });

    describe('Trimestre passado', () => {
        it.each(['2026-01-15', '2026-02-15', '2026-03-15'])('is October to December of the previous year on %s', (today) => {
            expect(pick('last-quarter', today)).toEqual({ from: '2025-10-01', to: '2025-12-31' });
        });

        it('is the quarter before inside the same year', () => {
            expect(pick('last-quarter', '2026-11-23')).toEqual({ from: '2026-07-01', to: '2026-09-30' });
        });
    });

    describe('Este ano', () => {
        it('is 1 January to 31 December', () => {
            expect(pick('this-year', '2026-07-15')).toEqual({ from: '2026-01-01', to: '2026-12-31' });
        });
    });

    describe('Ano passado', () => {
        it('is 1 January to 31 December of the year before', () => {
            expect(pick('last-year', '2026-07-15')).toEqual({ from: '2025-01-01', to: '2025-12-31' });
        });
    });
});

describe('todayIso', () => {
    it('uses the Europe/Lisbon day, not the UTC day', () => {
        // 23:30 UTC in July is 00:30 the next day in Lisbon (UTC+1).
        expect(todayIso(new Date('2026-07-15T23:30:00Z'))).toBe('2026-07-16');
    });

    it('keeps the same day when Lisbon is on UTC in winter', () => {
        expect(todayIso(new Date('2026-12-15T23:30:00Z'))).toBe('2026-12-15');
    });

    it('is a zero-padded Y-m-d day', () => {
        expect(todayIso(new Date('2026-03-05T12:00:00Z'))).toBe('2026-03-05');
    });
});

describe('parseIso and toIso', () => {
    it.each(['2028-02-29', '2026-12-31'])('round-trip %s', (day) => {
        expect(toIso(parseIso(day))).toBe(day);
    });

    it('parses to midday local time', () => {
        const date = parseIso('2026-12-31');

        expect([date.getFullYear(), date.getMonth(), date.getDate(), date.getHours()]).toEqual([2026, 11, 31, 12]);
    });
});

describe('formatRange', () => {
    it('writes day/month/year on both sides of the dash', () => {
        expect(formatRange({ from: '2026-11-01', to: '2026-11-30' })).toBe('01/11/2026 – 30/11/2026');
    });
});
