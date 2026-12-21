// @vitest-environment jsdom
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { cleanup, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, describe, expect, it } from 'vitest';

// Radix moves focus into the Content and back to the Trigger through these refs, so a re-vendor of components/ui/dialog.tsx must keep
// handing each ref the DOM node it renders (issue #499).

afterEach(cleanup);

describe('Dialog refs', () => {
    it('hands the Trigger, Content, Title and Description refs the nodes they render', () => {
        const trigger = createRef<HTMLButtonElement>();
        const content = createRef<HTMLDivElement>();
        const title = createRef<HTMLHeadingElement>();
        const description = createRef<HTMLParagraphElement>();

        render(
            <Dialog open>
                <DialogTrigger ref={trigger}>Nova marcação</DialogTrigger>
                <DialogContent ref={content}>
                    <DialogTitle ref={title}>Marcar atendimento</DialogTitle>
                    <DialogDescription ref={description}>Escolha o cliente e o serviço.</DialogDescription>
                </DialogContent>
            </Dialog>,
        );

        // The open dialog is modal, so it hides the rest of the page from screen readers, the Trigger included.
        expect(trigger.current).toBe(screen.getByRole('button', { name: 'Nova marcação', hidden: true }));
        expect(content.current).toBe(screen.getByRole('dialog'));
        expect(title.current).toBe(screen.getByRole('heading', { name: 'Marcar atendimento' }));
        expect(description.current).toBe(screen.getByText('Escolha o cliente e o serviço.'));
    });
});
