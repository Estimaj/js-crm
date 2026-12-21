// @vitest-environment jsdom
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// Radix places the Content next to the Trigger and moves focus between them through these refs, so a re-vendor of
// components/ui/popover.tsx must keep handing each ref the DOM node it renders (issue #499).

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

describe('Popover refs', () => {
    it('hands the Trigger and Content refs the nodes they render', () => {
        const trigger = createRef<HTMLButtonElement>();
        const content = createRef<HTMLDivElement>();

        render(
            <Popover open>
                <PopoverTrigger ref={trigger}>Período</PopoverTrigger>
                <PopoverContent ref={content}>Escolha as datas.</PopoverContent>
            </Popover>,
        );

        expect(trigger.current).toBe(screen.getByRole('button', { name: 'Período' }));
        expect(content.current).toBe(screen.getByRole('dialog'));
    });
});
