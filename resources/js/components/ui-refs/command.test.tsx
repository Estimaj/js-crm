// @vitest-environment jsdom
import { Command, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// The Cliente and Serviço pickers focus the input and scroll the list through cmdk, so a re-vendor of components/ui/command.tsx must keep
// handing each ref the DOM node it renders (issue #499).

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

describe('Command refs', () => {
    it('hands the Command, Input, List and Item refs the nodes they render', () => {
        const root = createRef<HTMLDivElement>();
        const input = createRef<HTMLInputElement>();
        const list = createRef<HTMLDivElement>();
        const item = createRef<HTMLDivElement>();

        render(
            // The cmdk root has no role and no text of its own, so it is found by a test id.
            <Command ref={root} data-testid="command">
                <CommandInput ref={input} placeholder="Pesquisar cliente…" />
                <CommandList ref={list}>
                    <CommandItem ref={item}>Maria Silva</CommandItem>
                    <CommandItem>Joana Costa</CommandItem>
                </CommandList>
            </Command>,
        );

        expect(root.current).toBe(screen.getByTestId('command'));
        expect(input.current).toBe(screen.getByRole('combobox'));
        expect(list.current).toBe(screen.getByRole('listbox'));
        expect(item.current).toBe(screen.getByRole('option', { name: 'Maria Silva' }));
    });
});
