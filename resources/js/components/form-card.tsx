import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { type ComponentProps, type ReactNode } from 'react';

/** A white card around a form. Use `FormField` for fields and `FormActions` for the buttons. */
export function FormCard({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div className={cn('bg-card rounded-xl border border-[#ece7e1] p-5 shadow-[0_2px_6px_rgba(55,35,21,0.02)] md:p-6', className)} {...props} />
    );
}

/** A field with an uppercase label. */
export function FormField({ label, htmlFor, className, children }: { label: string; htmlFor?: string; className?: string; children: ReactNode }) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            <Label htmlFor={htmlFor} className="text-muted-foreground text-xs font-bold tracking-[0.08em] uppercase">
                {label}
            </Label>
            {children}
        </div>
    );
}

/** The main button (mocha) and, optionally, a secondary one that links back. */
export function FormActions({
    submitLabel = 'Guardar',
    processing,
    cancelHref,
    cancelLabel = 'Cancelar',
    children,
}: {
    submitLabel?: string;
    processing?: boolean;
    cancelHref?: string;
    cancelLabel?: string;
    children?: ReactNode;
}) {
    return (
        <div className="border-border flex items-center justify-end gap-2 border-t pt-4">
            {children}
            {cancelHref && (
                <Button asChild variant="outline">
                    <Link href={cancelHref}>{cancelLabel}</Link>
                </Button>
            )}
            <Button type="submit" disabled={processing}>
                {submitLabel}
            </Button>
        </div>
    );
}
