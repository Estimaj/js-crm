/** A date range as Y-m-d strings, both days included. */
export type DateRange = { from: string; to: string };

export type QuickPick = { key: string; label: string; range: (today: string) => DateRange };

const pad = (value: number) => String(value).padStart(2, '0');

const iso = (year: number, month: number, day: number) => `${year}-${pad(month)}-${pad(day)}`;

/** A range from the first day of one month to the last day of another; months outside 1–12 roll over into the neighbouring years. */
function monthsRange(year: number, firstMonth: number, lastMonth: number): DateRange {
    const first = new Date(Date.UTC(year, firstMonth - 1, 1));
    const last = new Date(Date.UTC(year, lastMonth, 0));

    return {
        from: iso(first.getUTCFullYear(), first.getUTCMonth() + 1, 1),
        to: iso(last.getUTCFullYear(), last.getUTCMonth() + 1, last.getUTCDate()),
    };
}

function parts(day: string): { year: number; month: number } {
    const [year, month] = day.split('-').map(Number);

    return { year, month };
}

/** The first month of the calendar quarter (1, 4, 7 or 10) that holds the month. */
const quarterStart = (month: number) => Math.floor((month - 1) / 3) * 3 + 1;

/** Today as a Y-m-d day in the salon's time zone. */
export function todayIso(now: Date = new Date()): string {
    const found = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'Europe/Lisbon' })
            .formatToParts(now)
            .map((part) => [part.type, part.value]),
    );

    return `${found.year}-${found.month}-${found.day}`;
}

export const quickPicks: QuickPick[] = [
    {
        key: 'this-month',
        label: 'Este mês',
        range: (today) => {
            const { year, month } = parts(today);
            return monthsRange(year, month, month);
        },
    },
    {
        key: 'last-month',
        label: 'Mês passado',
        range: (today) => {
            const { year, month } = parts(today);
            return monthsRange(year, month - 1, month - 1);
        },
    },
    {
        key: 'this-quarter',
        label: 'Este trimestre',
        range: (today) => {
            const { year, month } = parts(today);
            const first = quarterStart(month);
            return monthsRange(year, first, first + 2);
        },
    },
    {
        key: 'last-quarter',
        label: 'Trimestre passado',
        range: (today) => {
            const { year, month } = parts(today);
            const first = quarterStart(month) - 3;
            return monthsRange(year, first, first + 2);
        },
    },
    { key: 'this-year', label: 'Este ano', range: (today) => monthsRange(parts(today).year, 1, 12) },
    { key: 'last-year', label: 'Ano passado', range: (today) => monthsRange(parts(today).year - 1, 1, 12) },
];

/** A Y-m-d day as a local-time Date at midday, so a calendar never shifts it across a day. */
export function parseIso(day: string): Date {
    const [year, month, date] = day.split('-').map(Number);
    return new Date(year, month - 1, date, 12);
}

export function toIso(date: Date): string {
    return iso(date.getFullYear(), date.getMonth() + 1, date.getDate());
}

/** "01/11/2026 – 30/11/2026". */
export function formatRange(range: DateRange): string {
    const format = (day: string) => day.split('-').reverse().join('/');
    return `${format(range.from)} – ${format(range.to)}`;
}
