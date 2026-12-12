import { describe, expect, it } from 'vitest';
import { longDate } from './today';

describe('longDate', () => {
    it('gives the long Portuguese date with a capital first letter', () => {
        expect(longDate(new Date('2026-11-23T12:00:00Z'))).toBe('Segunda-feira, 23 de novembro');
    });

    it('uses the Europe/Lisbon day, not the UTC day', () => {
        // 23:30 UTC on Sunday 22 November is 23:30 in Lisbon (UTC+0), so it stays Sunday.
        expect(longDate(new Date('2026-11-22T23:30:00Z'))).toBe('Domingo, 22 de novembro');
        // 23:30 UTC on Wednesday 15 July is 00:30 on Thursday 16 July in Lisbon (UTC+1).
        expect(longDate(new Date('2026-07-15T23:30:00Z'))).toBe('Quinta-feira, 16 de julho');
    });
});
