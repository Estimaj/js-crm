import type { ClientOption } from '@/types';

// The digits of a text, with spaces, brackets, dashes and other punctuation left out.
function digitsOf(text: string): string {
    return text.replace(/\D/g, '');
}

// Text folded for searching: lower case, with the accents removed, so "joao" finds "João".
function foldSearch(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Mn}/gu, '')
        .toLowerCase();
}

// Whether a Client matches what was typed in the Cliente field. Every word typed must appear in the name, in any order, ignoring case and accents, so "silva maria" finds "Maria Silva". A search with no letters is a phone search: it matches the phone's digits, so spaces and punctuation do not count on either side. An empty search matches every Client.
export function matchesClient(client: ClientOption, query: string): boolean {
    const words = foldSearch(query)
        .split(/\s+/)
        .filter((word) => word !== '');

    if (words.length === 0) {
        return true;
    }

    const name = foldSearch(client.name);

    if (words.every((word) => name.includes(word))) {
        return true;
    }

    // A search that mixes letters with digits is a name search only, so "joao 9" does not match by phone alone.
    if (/\p{L}/u.test(query)) {
        return false;
    }

    const digits = digitsOf(query);

    return digits !== '' && client.phone !== null && digitsOf(client.phone).includes(digits);
}

// Whether a search is a phone search: it has digits and no letters, the same test matchesClient makes. Creating a Client from a phone search fills Telefone, not Nome.
export function isPhoneSearch(query: string): boolean {
    return !/\p{L}/u.test(query) && digitsOf(query) !== '';
}
