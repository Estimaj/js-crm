import { cn } from '@/lib/utils';
import { HTMLAttributes, useEffect, useId, useRef } from 'react';

const CONTROLS = ['input', 'select', 'textarea', '[role="combobox"]', '[role="checkbox"]']
    .map((control) => `${control}:not([aria-hidden])`)
    .join(',');

/** The field the message sits under: the one control in the nearest sibling before it that has any, or the fieldset when that sibling holds several. */
function fieldOf(message: HTMLElement): Element | null {
    for (let sibling = message.previousElementSibling; sibling; sibling = sibling.previousElementSibling) {
        const controls = sibling.matches(CONTROLS) ? [sibling] : [...sibling.querySelectorAll(CONTROLS)];

        if (controls.length > 0) {
            return controls.length === 1 ? controls[0] : message.closest('fieldset');
        }
    }

    return null;
}

/**
 * A message under a field, or in a row, when the server refuses something. Screen readers announce it when it appears.
 * While it shows, the field above it is marked invalid and described by it, so the pages do not have to wire each field by hand.
 */
export default function InputError({ message, className = '', ...props }: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    const id = useId();
    const messageRef = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        const field = messageRef.current && fieldOf(messageRef.current);

        if (!field) {
            return;
        }

        const describedBy = (field.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean);
        field.setAttribute('aria-describedby', [...describedBy, id].join(' '));

        // A fieldset is a group, which cannot be invalid itself.
        if (!field.matches('fieldset')) {
            field.setAttribute('aria-invalid', 'true');
        }

        return () => {
            const rest = (field.getAttribute('aria-describedby') ?? '').split(' ').filter((other) => other !== '' && other !== id);

            if (rest.length > 0) {
                field.setAttribute('aria-describedby', rest.join(' '));
            } else {
                field.removeAttribute('aria-describedby');
            }

            field.removeAttribute('aria-invalid');
        };
    }, [id, message]);

    return message ? (
        <p id={id} ref={messageRef} role="alert" {...props} className={cn('text-sm text-red-600 dark:text-red-400', className)}>
            {message}
        </p>
    ) : null;
}
