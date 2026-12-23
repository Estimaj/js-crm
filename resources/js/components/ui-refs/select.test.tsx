// @vitest-environment jsdom
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// Radix places the Content against the Trigger and the chosen Item, and moves focus between them, through these refs, so a re-vendor of
// components/ui/select.tsx must keep handing each ref the DOM node it renders (issue #499).

// jsdom lacks what Radix and cmdk measure and scroll with.
beforeAll(() => {
    globalThis.ResizeObserver = class {
        observe() {}
        unobserve() {}
        disconnect() {}
    };
    Element.prototype.scrollIntoView = () => {};
});

afterEach(cleanup);

describe('Select refs', () => {
    it('hands the Trigger, Content and Item refs the nodes they render', () => {
        const trigger = createRef<HTMLButtonElement>();
        const content = createRef<HTMLDivElement>();
        const item = createRef<HTMLDivElement>();

        render(
            <Select open value="corte">
                <SelectTrigger ref={trigger} aria-label="Serviço">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent ref={content}>
                    <SelectItem ref={item} value="corte">
                        Corte
                    </SelectItem>
                    <SelectItem value="coloracao">Coloração</SelectItem>
                </SelectContent>
            </Select>,
        );

        // The open list is modal, so it hides the rest of the page from screen readers, the Trigger included.
        expect(trigger.current).toBe(screen.getByRole('combobox', { name: 'Serviço', hidden: true }));
        expect(content.current).toBe(screen.getByRole('listbox'));
        expect(item.current).toBe(screen.getByRole('option', { name: 'Corte' }));
    });
});
