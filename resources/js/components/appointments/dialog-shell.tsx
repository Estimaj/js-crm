import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { type ReactNode } from 'react';

/**
 * The window both Appointments dialogs share: uppercase label, serif title, a body that scrolls and a footer that stays in view.
 * The footer has two slots: `start` on the left, `end` on the right.
 * `titleAction` puts a small control after the title, outside the heading so the heading's text stays the title alone.
 * The description is for screen readers only unless `showDescription` is set, which shows it under the title.
 */
export default function DialogShell({
    label,
    title,
    description,
    showDescription = false,
    titleAction,
    start,
    end,
    onClose,
    children,
}: {
    label: string;
    title: string;
    description: string;
    showDescription?: boolean;
    titleAction?: ReactNode;
    start?: ReactNode;
    end: ReactNode;
    onClose: () => void;
    children: ReactNode;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="flex max-h-[90vh] max-w-xl flex-col gap-0 p-0">
                <div className="border-border border-b px-5 pt-5 pr-12 pb-4">
                    <div className="text-muted-foreground mb-1.5 text-xs font-bold tracking-[0.1em] uppercase">{label}</div>
                    <div className="flex items-center gap-1.5">
                        <DialogTitle>{title}</DialogTitle>
                        {titleAction}
                    </div>
                    <DialogDescription className={showDescription ? 'text-muted-foreground mt-1.5 text-sm' : 'sr-only'}>
                        {description}
                    </DialogDescription>
                </div>

                <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">{children}</div>

                <div className="border-border flex items-center justify-between gap-2 border-t px-5 py-3">
                    <div className="flex items-center gap-2">{start}</div>
                    <div className="flex items-center gap-2">{end}</div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
