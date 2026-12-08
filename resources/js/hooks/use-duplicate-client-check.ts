import { postJson } from '@/lib/post-json';
import { useCallback, useEffect, useRef, useState } from 'react';

export type DuplicateField = 'name' | 'phone';
export type DuplicateFlags = Record<DuplicateField, boolean>;

interface Options {
    /** The values the form holds now. A reply for a value its field no longer holds is not shown. */
    values: Record<DuplicateField, string>;
    /** The id of the Client being edited, left out of every check. Null on a new Client. */
    excludeClientId: number | null;
}

// The latest check of one field: the value it was for, and its reply once one came back. The first check of a field
// is the value the form opened with. Nothing was sent for it, so its reply stays null.
interface Check {
    value: string;
    reply: boolean | null;
}

/**
 * The "Cliente já existente" warning for Nome and Telefone on a Client form, new or being edited, and on the new-Client
 * fields of the appointment dialog.
 *
 * A field is checked when staff change it and leave it. A blank value is never checked. A value that differs from its
 * latest check is sent. A value that matches it shows that check's reply again once the reply has come back, and is sent
 * again only when that check still has no reply and staff changed the field. Never on focus, while typing, when the form
 * opens, or for a value the form itself set (see resetTo) that staff left unchanged. Each reply sets only the warning of
 * the field it checked, and a failed check shows nothing and blocks nothing. Every check sends excludeClientId, so the
 * Client being edited never warns about its own name or phone.
 */
export function useDuplicateClientCheck({ values, excludeClientId }: Options) {
    const [flags, setFlags] = useState<DuplicateFlags>({ name: false, phone: false });

    // The latest check of each field, so a field left with the value it was last checked with is not sent again.
    const latest = useRef<Record<DuplicateField, Check>>({
        name: { value: values.name, reply: null },
        phone: { value: values.phone, reply: null },
    });

    // Whether staff typed in a field since its latest check was sent, or since the form set its value (see resetTo). It
    // matters only for a latest check with no reply yet: that value is sent again when this is set, for example after it was
    // cleared and retyped.
    const changed = useRef<Record<DuplicateField, boolean>>({ name: false, phone: false });

    // The values the form holds now, for telling whether a reply is still current.
    const currentValues = useRef(values);
    const { name, phone } = values;

    useEffect(() => {
        currentValues.current = { name, phone };
    }, [name, phone]);

    // A staff member typed in a field: its warning clears until the field is left again.
    const markChanged = useCallback((field: DuplicateField) => {
        changed.current[field] = true;
        setFlags((current) => (current[field] ? { ...current, [field]: false } : current));
    }, []);

    // The form itself set these values, for example a search filling the new-Client fields or a picked Client clearing them.
    // They become the baseline: a field left unchanged with them is not checked, every warning clears, and a reply still on
    // its way for an earlier value is dropped.
    const resetTo = useCallback((next: Record<DuplicateField, string>) => {
        latest.current = {
            name: { value: next.name, reply: null },
            phone: { value: next.phone, reply: null },
        };
        changed.current = { name: false, phone: false };
        setFlags({ name: false, phone: false });
    }, []);

    // A staff member left a field. A value that differs from the latest check is sent. A value that matches it shows that
    // check's reply again once it has come back. A value that matches a check with no reply yet is sent only when staff
    // changed the field: a failed check retyped, a prefill cleared and retyped, or a value typed and reverted within one focus.
    const leftField = useCallback(
        (field: DuplicateField, value: string) => {
            if (value.trim() === '') {
                return;
            }

            const previous = latest.current[field];

            if (previous.value === value) {
                if (previous.reply !== null) {
                    setFlags((current) => ({ ...current, [field]: previous.reply === true }));
                    return;
                }

                // No reply to show yet: the value is the one the form set, or a check still on its way. Only a field staff changed is sent.
                if (!changed.current[field]) {
                    return;
                }
            }

            changed.current[field] = false;
            const check: Check = { value, reply: null };
            latest.current[field] = check;

            postJson<DuplicateFlags>('/clients/duplicate-check', { [field]: value, exclude_client_id: excludeClientId })
                .then((reply) => {
                    check.reply = reply[field] === true;

                    // Only the latest check may show, and only while the field still holds the value it checked.
                    if (latest.current[field] === check && currentValues.current[field] === value) {
                        setFlags((current) => ({ ...current, [field]: check.reply === true }));
                    }
                })
                .catch(() => {
                    // A failed check shows nothing and blocks nothing.
                });
        },
        [excludeClientId],
    );

    return { flags, markChanged, leftField, resetTo };
}

export type DuplicateCheck = ReturnType<typeof useDuplicateClientCheck>;
