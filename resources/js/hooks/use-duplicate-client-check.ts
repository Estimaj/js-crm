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
// is the value the form opened with, and a value the form set itself with resetTo is a check too. Nothing was sent for
// either, so its reply stays null.
interface Check {
    value: string;
    reply: boolean | null;
}

/**
 * The "Cliente já existente" warning for Nome and Telefone on a Client form, new or being edited, and on the new-Client
 * fields of the appointment dialog.
 *
 * A field is checked when staff change it and leave it. A blank value is never checked. A value that differs from its
 * latest check is sent. A value that matches a check whose reply has come back shows that reply, and is not sent again.
 * A value that matches a check with no reply (it failed, or is still in flight) is sent again once staff have changed the
 * field since. Never on focus, while typing, or when the form opens, and not for a value staff left unchanged, such as a
 * value the form set itself (see resetTo). Each reply sets only the warning of the field it checked, and a failed check
 * shows nothing and blocks nothing. Every check sends excludeClientId, so the Client being edited never warns about its
 * own name or phone.
 */
export function useDuplicateClientCheck({ values, excludeClientId }: Options) {
    const [flags, setFlags] = useState<DuplicateFlags>({ name: false, phone: false });

    // The latest check of each field, so a field left with the value it was last checked with is not sent again.
    const latestRef = useRef<Record<DuplicateField, Check>>({
        name: { value: values.name, reply: null },
        phone: { value: values.phone, reply: null },
    });

    // Whether staff typed in a field since its latest check was sent, or since the form set its value (see resetTo). It
    // matters only for a latest check with no reply yet: that value is sent again when this is set, for example after a
    // failed check was retyped, or a prefill was cleared and retyped.
    const changedRef = useRef<Record<DuplicateField, boolean>>({ name: false, phone: false });

    // The values the form holds now, for telling whether a reply is still current.
    const currentValuesRef = useRef(values);
    const { name, phone } = values;

    useEffect(() => {
        currentValuesRef.current = { name, phone };
    }, [name, phone]);

    // A staff member typed in a field: its warning clears until the field is left again.
    const markChanged = useCallback((field: DuplicateField) => {
        changedRef.current[field] = true;
        setFlags((current) => (current[field] ? { ...current, [field]: false } : current));
    }, []);

    // The form itself set these values, for example a search filling the new-Client fields or a picked Client clearing them.
    // They become the baseline: a field left unchanged with them is not checked, every warning clears, and a reply still on
    // its way for an earlier value is dropped.
    const resetTo = useCallback((next: Record<DuplicateField, string>) => {
        latestRef.current = {
            name: { value: next.name, reply: null },
            phone: { value: next.phone, reply: null },
        };
        changedRef.current = { name: false, phone: false };
        setFlags({ name: false, phone: false });
    }, []);

    // A staff member left a field. A value that differs from the latest check is sent. A value that matches it shows that
    // check's reply again once it has come back. A value that matches a check with no reply yet, one still on its way or
    // one that failed, is sent only when staff changed the field since that check.
    const leftField = useCallback(
        (field: DuplicateField, value: string) => {
            if (value.trim() === '') {
                return;
            }

            const previous = latestRef.current[field];

            if (previous.value === value) {
                if (previous.reply !== null) {
                    setFlags((current) => ({ ...current, [field]: previous.reply === true }));
                    return;
                }

                if (!changedRef.current[field]) {
                    return;
                }
            }

            changedRef.current[field] = false;
            const check: Check = { value, reply: null };
            latestRef.current[field] = check;

            postJson<DuplicateFlags>('/clients/duplicate-check', { [field]: value, exclude_client_id: excludeClientId })
                .then((reply) => {
                    check.reply = reply[field] === true;

                    // Only the latest check may show, and only while the field still holds the value it checked.
                    if (latestRef.current[field] === check && currentValuesRef.current[field] === value) {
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
