// @vitest-environment jsdom
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// Radix places the Content next to the Trigger and moves focus between them and the Items through these refs, so a re-vendor of
// components/ui/dropdown-menu.tsx must keep handing each ref the DOM node it renders (issue #499).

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

describe('DropdownMenu refs', () => {
    it('hands the Trigger, Content and Item refs the nodes they render', () => {
        const trigger = createRef<HTMLButtonElement>();
        const content = createRef<HTMLDivElement>();
        const item = createRef<HTMLDivElement>();

        render(
            <DropdownMenu open>
                <DropdownMenuTrigger ref={trigger}>Conta</DropdownMenuTrigger>
                <DropdownMenuContent ref={content}>
                    <DropdownMenuItem ref={item}>Terminar sessão</DropdownMenuItem>
                    <DropdownMenuItem>Definições</DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>,
        );

        // The open menu is modal, so it hides the rest of the page from screen readers, the Trigger included.
        expect(trigger.current).toBe(screen.getByRole('button', { name: 'Conta', hidden: true }));
        expect(content.current).toBe(screen.getByRole('menu'));
        expect(item.current).toBe(screen.getByRole('menuitem', { name: 'Terminar sessão' }));
    });
});
