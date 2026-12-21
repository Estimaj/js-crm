// @vitest-environment jsdom
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, describe, expect, it } from 'vitest';

// Radix moves focus into the Content and back to the Trigger through these refs, so a re-vendor of components/ui/sheet.tsx must keep
// handing each ref the DOM node it renders (issue #499).

afterEach(cleanup);

describe('Sheet refs', () => {
    it('hands the Trigger, Content, Title and Description refs the nodes they render', () => {
        const trigger = createRef<HTMLButtonElement>();
        const content = createRef<HTMLDivElement>();
        const title = createRef<HTMLHeadingElement>();
        const description = createRef<HTMLParagraphElement>();

        render(
            <Sheet open>
                <SheetTrigger ref={trigger}>Menu</SheetTrigger>
                <SheetContent ref={content}>
                    <SheetTitle ref={title}>Navegação</SheetTitle>
                    <SheetDescription ref={description}>As páginas do salão.</SheetDescription>
                </SheetContent>
            </Sheet>,
        );

        // The open sheet is modal, so it hides the rest of the page from screen readers, the Trigger included.
        expect(trigger.current).toBe(screen.getByRole('button', { name: 'Menu', hidden: true }));
        expect(content.current).toBe(screen.getByRole('dialog'));
        expect(title.current).toBe(screen.getByRole('heading', { name: 'Navegação' }));
        expect(description.current).toBe(screen.getByText('As páginas do salão.'));
    });
});
