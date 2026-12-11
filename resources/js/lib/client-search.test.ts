import type { ClientOption } from '@/types';
import { describe, expect, it } from 'vitest';
import { isPhoneSearch, matchesClient } from './client-search';

const maria: ClientOption = { id: 1, name: 'Maria Silva', phone: '912 345 678', colour_formula: null };
const joao: ClientOption = { id: 2, name: 'João Pereira', phone: '+351 21 555-0199', colour_formula: 'Loiro 9.1' };
const ana: ClientOption = { id: 3, name: 'Ana Costa', phone: null, colour_formula: null };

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

describe('matchesClient', () => {
    it('matches every client for an empty or whitespace-only search', () => {
        for (const client of [maria, joao, ana]) {
            expect(matchesClient(client, '')).toBe(true);
            expect(matchesClient(client, '   ')).toBe(true);
        }
    });

    it('requires every word, in any order', () => {
        expect(matchesClient(maria, 'silva maria')).toBe(true);
        expect(matchesClient(maria, 'maria silva')).toBe(true);
        expect(matchesClient(maria, 'maria pereira')).toBe(false);
    });

    it('ignores case and accents', () => {
        expect(matchesClient(joao, 'joao')).toBe(true);
        expect(matchesClient(joao, 'JOÃO')).toBe(true);
        expect(matchesClient(joao, 'joão')).toBe(true);
    });

    it('matches a digits-only search against the phone digits, ignoring spaces and punctuation', () => {
        expect(matchesClient(maria, '912 345')).toBe(true);
        expect(matchesClient(maria, '912-345')).toBe(true);
        expect(matchesClient(joao, '+351 21')).toBe(true);
        expect(matchesClient(joao, '21 555 0199')).toBe(true);
        expect(matchesClient(maria, '999')).toBe(false);
    });

    it('does not match a mixed search by phone', () => {
        // Maria's phone has a 9 and Joao's phone has a 9, but a search with letters is a name search only.
        expect(matchesClient(maria, 'joao 9')).toBe(false);
        expect(matchesClient(joao, 'pereira 9')).toBe(false);
    });

    it('does not match a phone search for a client with no phone', () => {
        expect(matchesClient(ana, '912')).toBe(false);
    });
});
