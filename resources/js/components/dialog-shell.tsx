import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { dialogOpener, hasOpenDialog } from '@/lib/opener';
import { Link } from '@inertiajs/react';
import { SquareArrowOutUpRight } from 'lucide-react';
import { type ReactNode, useState } from 'react';

/**
 * The window the app's dialogs share: uppercase label, serif title, a body that scrolls and a footer that stays in view.
 * With no `children` the body is left out. `onOpenAutoFocus` and `onCloseAutoFocus` decide where focus goes on open and on close; by default Radix focuses the first control, and focus returns to the control that opened the dialog.
 * The footer has two slots: `start` on the left, `end` on the right. On a phone too narrow for both, `end` goes on a line of its own, and its buttons wrap if they still do not fit.
 * `titleLink` makes the title a link and puts its label under the title, so the name and the label open the same page. The heading's text stays the title alone.
 * The description is for screen readers only unless `showDescription` is set, which shows it under the title.
 */
export default function DialogShell({
    label,
    title,
    description,
    showDescription = false,
    titleLink,
    start,
    end,
    onClose,
    onOpenAutoFocus,
    onCloseAutoFocus,
    children,
}: {
    label: string;
    title: string;
    description: string;
    showDescription?: boolean;
    titleLink?: { href: string; label: string };
    start?: ReactNode;
    end: ReactNode;
    onClose: () => void;
    onOpenAutoFocus?: (event: Event) => void;
    onCloseAutoFocus?: (event: Event) => void;
    children?: ReactNode;
}) {
    // Radix gives focus back only to a DialogTrigger, and these dialogs have none: the page renders them once open.
    const [opener] = useState(dialogOpener);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className="flex max-h-[90vh] flex-col gap-0 p-0 sm:max-w-xl"
                onOpenAutoFocus={onOpenAutoFocus}
                onCloseAutoFocus={
                    onCloseAutoFocus ??
                    ((event) => {
                        event.preventDefault();

                        // Another dialog may have taken this one's place, and focus is already in it.
                        if (!hasOpenDialog()) {
                            opener?.focus();
                        }
                    })
                }
            >
                <div className="border-border border-b px-5 pt-5 pr-12 pb-4">
                    <div className="text-muted-foreground mb-1.5 text-xs font-bold tracking-[0.1em] uppercase">{label}</div>
                    {titleLink ? (
                        <Link
                            href={titleLink.href}
                            className="group focus-visible:ring-ring block w-fit max-w-full rounded-sm focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden"
                        >
                            <DialogTitle>{title}</DialogTitle>
                            <span className="text-muted-foreground group-hover:text-foreground mt-1.5 flex items-center gap-1.5 text-sm transition-colors">
                                {titleLink.label}
                                <SquareArrowOutUpRight aria-hidden className="size-3.5 shrink-0" />
                            </span>
                        </Link>
                    ) : (
                        <DialogTitle>{title}</DialogTitle>
                    )}
                    <DialogDescription className={showDescription ? 'text-muted-foreground mt-1.5 text-sm' : 'sr-only'}>
                        {description}
                    </DialogDescription>
                </div>

                {children !== undefined && <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">{children}</div>}

                <div className="border-border flex flex-wrap items-center justify-between gap-2 border-t px-5 py-3">
                    <div className="flex items-center gap-2">{start}</div>
                    <div className="ml-auto flex flex-wrap items-center justify-end gap-2">{end}</div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
