// @vitest-environment jsdom
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// Radix places the Content next to the Trigger through these refs, so a re-vendor of components/ui/tooltip.tsx must keep handing each ref
// the DOM node it renders (issue #499).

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

describe('Tooltip refs', () => {
    it('hands the Trigger and Content refs the nodes they render', () => {
        const trigger = createRef<HTMLButtonElement>();
        const content = createRef<HTMLDivElement>();

        render(
            <TooltipProvider>
                <Tooltip open>
                    <TooltipTrigger ref={trigger}>Paga</TooltipTrigger>
                    <TooltipContent ref={content}>Ligada a uma despesa</TooltipContent>
                </Tooltip>
            </TooltipProvider>,
        );

        expect(trigger.current).toBe(screen.getByRole('button', { name: 'Paga' }));
        expect(content.current).toBe(screen.getByRole('tooltip'));
    });
});
