import { describe, expect, it } from 'vitest';
import type { SelectOption } from './option-search';
import { isPhoneSearch, matchesOption } from './option-search';

const maria: SelectOption = { value: '1', label: 'Maria Silva', extra: '912 345 678' };
const joao: SelectOption = { value: '2', label: 'João Pereira', extra: '+351 21 555-0199' };
const ana: SelectOption = { value: '3', label: 'Ana Costa' };

describe('isPhoneSearch', () => {
    it('is true for digits with spaces and punctuation', () => {
        expect(isPhoneSearch('912345678')).toBe(true);
        expect(isPhoneSearch('912 345 678')).toBe(true);
        expect(isPhoneSearch('+351 912-345-678')).toBe(true);
        expect(isPhoneSearch('(21) 555.0199')).toBe(true);
    });

    it('is false when the search has letters', () => {
        expect(isPhoneSearch('joao')).toBe(false);
        expect(isPhoneSearch('Maria')).toBe(false);
    });

    it('is false for an empty or whitespace-only search', () => {
        expect(isPhoneSearch('')).toBe(false);
        expect(isPhoneSearch('   ')).toBe(false);
    });

    it('is false for a search that mixes letters with digits', () => {
        expect(isPhoneSearch('joao 9')).toBe(false);
        expect(isPhoneSearch('9 joao')).toBe(false);
    });
});

describe('matchesOption', () => {
    it('matches every option for an empty or whitespace-only search', () => {
        for (const option of [maria, joao, ana]) {
            expect(matchesOption(option, '')).toBe(true);
            expect(matchesOption(option, '   ')).toBe(true);
        }
    });

    it('requires every word, in any order', () => {
        expect(matchesOption(maria, 'silva maria')).toBe(true);
        expect(matchesOption(maria, 'maria silva')).toBe(true);
        expect(matchesOption(maria, 'maria pereira')).toBe(false);
    });

    it('ignores case and accents', () => {
        expect(matchesOption(joao, 'joao')).toBe(true);
        expect(matchesOption(joao, 'JOÃO')).toBe(true);
        expect(matchesOption(joao, 'joão')).toBe(true);
    });

    it('matches a digits-only search against the extra digits, ignoring spaces and punctuation', () => {
        expect(matchesOption(maria, '912 345')).toBe(true);
        expect(matchesOption(maria, '912-345')).toBe(true);
        expect(matchesOption(joao, '+351 21')).toBe(true);
        expect(matchesOption(joao, '21 555 0199')).toBe(true);
        expect(matchesOption(maria, '999')).toBe(false);
    });

    it('does not match a mixed search by the extra text', () => {
        // Maria's extra text has a 9 and Joao's has a 9, but a search with letters is a text search only.
        expect(matchesOption(maria, 'joao 9')).toBe(false);
        expect(matchesOption(joao, 'pereira 9')).toBe(false);
    });

    it('does not match a digits search for an option with no extra text', () => {
        expect(matchesOption(ana, '912')).toBe(false);
    });
});
