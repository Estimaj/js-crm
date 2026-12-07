import { postJson } from '@/lib/post-json';
import { useCallback, useEffect, useRef, useState } from 'react';

export type DuplicateField = 'name' | 'phone';
export type DuplicateFlags = Record<DuplicateField, boolean>;

interface DuplicateReply {
    name: boolean;
    phone: boolean;
}

interface Options {
    /** Off where the warning does not apply: the check never runs and no warning shows. */
    enabled: boolean;
    /** The values the form holds now. A reply for a value its field no longer holds is dropped. */
    values: Record<DuplicateField, string>;
}

/**
 * The "Cliente já existente" warning for Nome and Telefone on a new Client.
 *
 * A field is checked when it is left after the user changed it. Never on focus, while typing, when the form opens,
 * or when a value is filled in by the form itself. Each reply sets only the warning of the field it checked, and a
 * failed check shows nothing and blocks nothing.
 */
export function useDuplicateClientCheck({ enabled, values }: Options) {
    const [flags, setFlags] = useState<DuplicateFlags>({ name: false, phone: false });

    // Fields the user changed since they were last checked.
    const changed = useRef<DuplicateFlags>({ name: false, phone: false });

    // The values the form holds now, for telling whether a reply is still current.
    const latest = useRef(values);
    const { name, phone } = values;

    useEffect(() => {
        latest.current = { name, phone };
    }, [name, phone]);

    // The user typed in a field: its warning clears until the field is checked again.
    const changedField = useCallback((field: DuplicateField) => {
        changed.current[field] = true;
        setFlags((current) => (current[field] ? { ...current, [field]: false } : current));
    }, []);

    // The user left a field: check it when it changed since the last check.
    const leftField = useCallback(
        (field: DuplicateField, value: string) => {
            if (!enabled || !changed.current[field]) {
                return;
            }

            changed.current[field] = false;

            if (value.trim() === '') {
                return;
            }

            postJson<DuplicateReply>('/clients/duplicate-check', { [field]: value })
                .then((reply) => {
                    if (latest.current[field] !== value) {
                        return;
                    }

                    setFlags((current) => ({ ...current, [field]: reply[field] === true }));
                })
                .catch(() => {
                    // A failed check shows nothing and blocks nothing.
                });
        },
        [enabled],
    );

    return { flags, changedField, leftField };
}
