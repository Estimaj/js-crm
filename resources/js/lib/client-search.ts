import type { ClientOption } from '@/types';

// Text folded for searching: lower case, with the accents removed, so "joao" finds "João".
export function foldSearch(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Mn}/gu, '')
        .toLowerCase();
}

// Whether a Client matches what was typed in the Cliente field. Any part of the name matches, ignoring case and accents. The phone matches on its digits, so spaces and punctuation do not count on either side. An empty search matches every Client.
export function matchesClient(client: ClientOption, query: string): boolean {
    const text = foldSearch(query).trim();

    if (text === '' || foldSearch(client.name).includes(text)) {
        return true;
    }

    const digits = query.replace(/\D/g, '');

    return digits !== '' && client.phone !== null && client.phone.replace(/\D/g, '').includes(digits);
}
