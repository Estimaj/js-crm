import { describe, expect, it } from 'vitest';
import {
    DAY_END,
    PX_PER_MINUTE,
    appointmentBox,
    blockBox,
    blockRange,
    clock,
    duration,
    gridHours,
    gridMinutes,
    gridSlots,
    readSlot,
    shiftDate,
} from './appointment-grid';

// A grid start the server could send: the day's earliest item at 06:00.
const FIRST_MINUTE = 6 * 60;

describe('gridMinutes', () => {
    it('runs from the start to midnight', () => {
        expect(gridMinutes(9 * 60)).toBe(15 * 60);
        expect(gridMinutes(5 * 60)).toBe(19 * 60);
        expect(gridMinutes(0)).toBe(DAY_END);
    });
});

describe('gridHours', () => {
    it('labels each whole hour after the start, up to 23:00', () => {
        expect(gridHours(9 * 60)).toEqual([10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23]);
        expect(gridHours(22 * 60)).toEqual([23]);
    });

    it('skips the hour at the top edge but keeps the next one when the start is between hours', () => {
        expect(gridHours(9 * 60 + 30)[0]).toBe(10);
        expect(gridHours(5 * 60)[0]).toBe(6);
    });

    it('labels nothing when the grid starts in the last hour', () => {
        expect(gridHours(23 * 60)).toEqual([]);
        expect(gridHours(23 * 60 + 30)).toEqual([]);
    });
});

describe('gridSlots', () => {
    it('steps from an aligned start by the slot, up to midnight', () => {
        expect(gridSlots(23 * 60, 30)).toEqual([
            { start: 23 * 60, minutes: 30 },
            { start: 23 * 60 + 30, minutes: 30 },
        ]);
        expect(gridSlots(9 * 60, 60)).toHaveLength(15);
    });

    it('makes the first slot short and aligns the rest when the start falls between slots', () => {
        const slots = gridSlots(8 * 60 + 30, 60);

        expect(slots[0]).toEqual({ start: 8 * 60 + 30, minutes: 30 });
        expect(slots[1]).toEqual({ start: 9 * 60, minutes: 60 });
        expect(slots.slice(1).every((s) => s.start % 60 === 0)).toBe(true);
    });

    it('covers the grid exactly, whatever the start and slot', () => {
        for (const slot of [15, 30, 60]) {
            for (const start of [0, 5 * 60 + 50, 8 * 60 + 30, 12 * 60 + 7, 23 * 60 + 59]) {
                expect(gridSlots(start, slot).reduce((sum, s) => sum + s.minutes, 0)).toBe(gridMinutes(start));
            }
        }
    });
});

describe('clock', () => {
    it('writes minutes since midnight as hh:mm', () => {
        expect(clock(0)).toBe('00:00');
        expect(clock(5 * 60 + 7)).toBe('05:07');
        expect(clock(23 * 60 + 59)).toBe('23:59');
    });

    it('writes the end of the day as 24:00', () => {
        expect(clock(24 * 60)).toBe('24:00');
    });
});

describe('blockRange', () => {
    it('labels a block that runs to midnight as ending at 23:59, the Fim the form holds', () => {
        expect(blockRange(22 * 60, 120)).toBe('22:00–23:59');
    });

    it('labels a block that already ends at 23:59 the same way', () => {
        expect(blockRange(18 * 60, 23 * 60 + 59 - 18 * 60)).toBe('18:00–23:59');
    });

    it('labels a block that ends before midnight as it is', () => {
        expect(blockRange(9 * 60, 90)).toBe('09:00–10:30');
        expect(blockRange(23 * 60, 58)).toBe('23:00–23:58');
    });
});

describe('duration', () => {
    it('writes minutes as hours and minutes', () => {
        expect(duration(90)).toBe('1h 30min');
        expect(duration(60)).toBe('1h');
        expect(duration(45)).toBe('45min');
    });

    it('drops the minutes on a whole number of hours and the hours under one', () => {
        expect(duration(120)).toBe('2h');
        expect(duration(0)).toBe('0min');
    });
});

describe('readSlot', () => {
    it.each([15, 30, 60])('keeps a stored slot of %i minutes', (minutes) => {
        expect(readSlot(() => String(minutes))).toBe(minutes);
    });

    it('defaults to 30 when nothing is stored', () => {
        expect(readSlot(() => null)).toBe(30);
    });

    it.each(['45', '0', '', 'abc', '15.5', '-15'])('defaults to 30 for the stored value %j', (stored) => {
        expect(readSlot(() => stored)).toBe(30);
    });

    it('falls back to 30 when the read throws', () => {
        expect(
            readSlot(() => {
                throw new Error('storage is blocked');
            }),
        ).toBe(30);
    });
});

describe('shiftDate', () => {
    it('steps within a month', () => {
        expect(shiftDate('2026-12-12', 1)).toBe('2026-12-13');
        expect(shiftDate('2026-12-12', 7)).toBe('2026-12-19');
    });

    it('crosses the end of a month, forwards and backwards', () => {
        expect(shiftDate('2026-01-31', 1)).toBe('2026-02-01');
        expect(shiftDate('2026-03-01', -1)).toBe('2026-02-28');
        expect(shiftDate('2026-04-28', 7)).toBe('2026-05-05');
    });

    it('crosses the end of a year, forwards and backwards', () => {
        expect(shiftDate('2026-12-31', 1)).toBe('2027-01-01');
        expect(shiftDate('2027-01-01', -1)).toBe('2026-12-31');
        expect(shiftDate('2026-12-29', 7)).toBe('2027-01-05');
    });

    it('counts the leap day', () => {
        expect(shiftDate('2028-02-28', 1)).toBe('2028-02-29');
        expect(shiftDate('2028-02-29', 1)).toBe('2028-03-01');
        expect(shiftDate('2028-03-01', -1)).toBe('2028-02-29');
        expect(shiftDate('2027-02-28', 1)).toBe('2027-03-01');
    });

    it('leaves the date alone for a step of zero', () => {
        expect(shiftDate('2026-12-12', 0)).toBe('2026-12-12');
    });
});

describe('appointmentBox', () => {
    it('puts an Appointment at the grid start at the top of the grid', () => {
        expect(appointmentBox(FIRST_MINUTE, 60, FIRST_MINUTE)).toEqual({ top: 0, height: 60 * PX_PER_MINUTE });
    });

    it('takes the top from the minutes after the grid start', () => {
        expect(appointmentBox(FIRST_MINUTE + 90, 45, FIRST_MINUTE).top).toBe(90 * PX_PER_MINUTE);
    });

    it('takes the height from the duration', () => {
        expect(appointmentBox(FIRST_MINUTE + 30, 15, FIRST_MINUTE).height).toBe(15 * PX_PER_MINUTE);
        expect(appointmentBox(FIRST_MINUTE + 30, 120, FIRST_MINUTE).height).toBe(120 * PX_PER_MINUTE);
    });
});

describe('blockBox', () => {
    it('puts a time block that starts inside the grid where an Appointment would sit', () => {
        expect(blockBox(FIRST_MINUTE + 90, 45, FIRST_MINUTE)).toEqual(appointmentBox(FIRST_MINUTE + 90, 45, FIRST_MINUTE));
        expect(blockBox(FIRST_MINUTE, 60, FIRST_MINUTE)).toEqual({ top: 0, height: 60 * PX_PER_MINUTE });
    });

    it('clips a time block that starts before the grid start to the top of the grid', () => {
        expect(blockBox(FIRST_MINUTE - 60, 180, FIRST_MINUTE)).toEqual({ top: 0, height: 120 * PX_PER_MINUTE });
    });

    it('keeps only the part of a time block that ends after the grid start', () => {
        expect(blockBox(FIRST_MINUTE - 30, 45, FIRST_MINUTE).height).toBe(15 * PX_PER_MINUTE);
    });

    it('gives a time block that ends exactly at the grid start no height', () => {
        expect(blockBox(FIRST_MINUTE - 60, 60, FIRST_MINUTE)).toEqual({ top: 0, height: 0 });
    });

    it('gives a time block wholly before the grid start no height', () => {
        expect(blockBox(0, 60, FIRST_MINUTE)).toEqual({ top: 0, height: 0 });
        expect(blockBox(FIRST_MINUTE - 120, 30, FIRST_MINUTE)).toEqual({ top: 0, height: 0 });
    });
});
