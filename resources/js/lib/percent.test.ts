import { describe, expect, it } from 'vitest';
import { formatPercent, shareBarWidth } from './percent';

describe('formatPercent', () => {
    it('prints one decimal with a comma', () => {
        expect(formatPercent(40.2)).toBe('40,2%');
        expect(formatPercent(40)).toBe('40,0%');
        expect(formatPercent(0.5)).toBe('0,5%');
    });

    it('keeps the sign of a negative share', () => {
        expect(formatPercent(-39.2)).toBe('-39,2%');
    });

    it('prints a share above 100 as it is', () => {
        expect(formatPercent(139.2)).toBe('139,2%');
    });

    it('never prints a negative zero', () => {
        expect(formatPercent(-0)).toBe('0,0%');
        expect(formatPercent(0)).toBe('0,0%');
    });

    it('prints a dash when there is no share', () => {
        expect(formatPercent(null)).toBe('—');
    });
});

describe('shareBarWidth', () => {
    it('is the share itself between 0 and 100', () => {
        expect(shareBarWidth(17.5)).toBe(17.5);
        expect(shareBarWidth(100)).toBe(100);
    });

    it('caps a share above 100 at a full track', () => {
        expect(shareBarWidth(139.2)).toBe(100);
    });

    it('shows no bar for a zero, negative or missing share', () => {
        expect(shareBarWidth(0)).toBeNull();
        expect(shareBarWidth(-39.2)).toBeNull();
        expect(shareBarWidth(null)).toBeNull();
    });
});
