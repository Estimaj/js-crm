// One choice of a searchable select: the value it stores, the text shown, and optional extra text that is searched but not shown as the choice's name.
export interface SelectOption {
    value: string;
    label: string;
    extra?: string;
}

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

// Whether an option matches what was typed in a searchable select. Every word typed must appear in the text shown, in any order, ignoring case and accents, so "silva maria" finds "Maria Silva". A search with no letters is a digits search: it also matches the digits of the option's extra text, so spaces and punctuation do not count on either side (a Client's phone). An empty search matches every option.
export function matchesOption(option: SelectOption, query: string): boolean {
    const words = foldSearch(query)
        .split(/\s+/)
        .filter((word) => word !== '');

    if (words.length === 0) {
        return true;
    }

    const label = foldSearch(option.label);

    if (words.every((word) => label.includes(word))) {
        return true;
    }

    // A search that mixes letters with digits is a text search only, so "joao 9" does not match by the extra text alone.
    if (!isPhoneSearch(query)) {
        return false;
    }

    return option.extra !== undefined && digitsOf(option.extra).includes(digitsOf(query));
}

// Whether a search is a digits (phone) search: it has digits and no letters, the same test matchesOption makes. Picking "+ Novo cliente" from a phone search fills Telefone, not Nome.
export function isPhoneSearch(query: string): boolean {
    return !/\p{L}/u.test(query) && digitsOf(query) !== '';
}
