import { cn } from '@/lib/utils';
import { Command as CommandPrimitive } from 'cmdk';
import { SearchIcon } from 'lucide-react';
import * as React from 'react';

// shadcn's command component, built on cmdk. cmdk is the one library the Cliente picker adds: it gives a list that filters as Staff type and
// that the arrow keys walk. No helper in resources/js/lib or app/Support does that, and the Radix packages the project already uses have no
// combobox. Its other dependencies were already in package-lock.json.
// Kept from before the radix-vega sync: CommandInput keeps its own wrapper instead of upstream's input-group component, which the project does
// not have, and CommandItem draws no check icon, because searchable-select draws its own at the end of each row. The p-1 sits on CommandList
// instead of Command, so the line under the search field runs edge to edge.

function Command({ className, ...props }: React.ComponentProps<typeof CommandPrimitive>) {
    return (
        <CommandPrimitive
            data-slot="command"
            className={cn('bg-popover text-popover-foreground flex size-full flex-col overflow-hidden rounded-xl!', className)}
            {...props}
        />
    );
}

function CommandInput({ className, ...props }: React.ComponentProps<typeof CommandPrimitive.Input>) {
    return (
        <div data-slot="command-input-wrapper" className="border-border flex items-center gap-2 border-b px-3">
            <SearchIcon className="text-muted-foreground size-4 shrink-0 opacity-50" />
            <CommandPrimitive.Input
                data-slot="command-input"
                className={cn(
                    'placeholder:text-muted-foreground flex h-10 w-full rounded-md bg-transparent py-3 text-sm outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
                    className,
                )}
                {...props}
            />
        </div>
    );
}

function CommandList({ className, ...props }: React.ComponentProps<typeof CommandPrimitive.List>) {
    return (
        <CommandPrimitive.List
            data-slot="command-list"
            className={cn('max-h-72 scroll-py-1 overflow-x-hidden overflow-y-auto p-1 outline-none', className)}
            {...props}
        />
    );
}

function CommandItem({ className, ...props }: React.ComponentProps<typeof CommandPrimitive.Item>) {
    return (
        <CommandPrimitive.Item
            data-slot="command-item"
            className={cn(
                "group/command-item data-selected:bg-muted data-selected:text-foreground data-selected:**:[svg]:text-foreground relative flex cursor-default items-center gap-2 rounded-sm px-2 py-1.5 text-sm outline-hidden select-none in-data-[slot=dialog-content]:rounded-lg! data-[disabled=true]:pointer-events-none data-[disabled=true]:opacity-50 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
                className,
            )}
            {...props}
        />
    );
}

export { Command, CommandInput, CommandItem, CommandList };
