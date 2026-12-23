import { cn } from '@/lib/utils';
import * as React from 'react';

// Upstream's field-sizing-content is left out: it makes the browser ignore `rows`, which the forms use for the height.
// The background, text and focus ring are the Input's, so both look the same side by side.
function Textarea({ className, ...props }: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            data-slot="textarea"
            className={cn(
                'border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/20 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 flex min-h-16 w-full rounded-md border bg-card px-2.5 py-2 text-sm text-[#51453c] shadow-xs transition-[color,box-shadow] outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:ring-3 aria-invalid:focus-visible:ring-destructive',
                className,
            )}
            {...props}
        />
    );
}

export { Textarea };
