import { describe, expect, it } from 'vitest';
import matchingRulesText from '../../../tests/Fixtures/matching-rules.json?raw';
import type { SelectOption } from './option-search';
import { matchesOption } from './option-search';

// One row of the decision table in tests/Fixtures/matching-rules.json. The server column of the same rows is checked by
// tests/Feature/Clients/MatchingRulesTableTest.php.
interface MatchingRule {
    id: string;
    kind: 'name' | 'phone';
    storedName: string;
    typedName: string | null;
    storedPhone: string | null;
    typedPhone: string | null;
    picker: boolean;
    server: boolean;
    reason: 'intended' | 'known gap' | 'known bug';
    note: string;
}

const REASONS: string[] = ['intended', 'known gap', 'known bug'];

const { rows } = JSON.parse(matchingRulesText) as { rows: MatchingRule[] };

// The option as client-field.tsx builds it: the Client's name is the label, and its phone is the extra text.
function clientOption(row: MatchingRule): SelectOption {
    return { value: row.id, label: row.storedName, extra: row.storedPhone ?? undefined };
}

// What staff typed for the row's kind: a name row searches with the name, a phone row with the phone.
function typedFor(row: MatchingRule): string {
    const typed = row.kind === 'name' ? row.typedName : row.typedPhone;

    if (typed === null) {
        throw new Error(`Row ${row.id} has no typed ${row.kind}.`);
    }

    return typed;
}

describe('matching rules table: picker column', () => {
    it('has unique ids and only known kinds and reasons', () => {
        const ids = rows.map((row) => row.id);

        expect(new Set(ids).size, 'row ids must be unique').toBe(ids.length);

        for (const row of rows) {
            expect(['name', 'phone'], `row ${row.id}: kind`).toContain(row.kind);
            expect(REASONS, `row ${row.id}: reason`).toContain(row.reason);
        }
    });

    it('fills the typed field of each row by its kind', () => {
        for (const row of rows) {
            if (row.kind === 'name') {
                expect(row.typedName, `row ${row.id}: typed name`).not.toBeNull();
                expect(row.typedPhone, `row ${row.id}: a name row has no typed phone`).toBeNull();
                expect(row.storedPhone, `row ${row.id}: a name row has no stored phone`).toBeNull();
            } else {
                expect(row.typedPhone, `row ${row.id}: typed phone`).not.toBeNull();
                expect(row.typedName, `row ${row.id}: a phone row has no typed name`).toBeNull();
                expect(row.storedPhone, `row ${row.id}: stored phone`).not.toBeNull();
            }
        }
    });

    it.each(rows)('$id: the picker answers as the table says', (row) => {
        const verdict = matchesOption(clientOption(row), typedFor(row));

        expect(
            verdict,
            `Row ${row.id} (${row.reason}): the picker's verdict differs from the table. If a change caused it, update the row in tests/Fixtures/matching-rules.json and the entry in docs/tech-debt.md in the same change.`,
        ).toBe(row.picker);
    });
});
