import { ChevronLeft, ChevronRight } from 'lucide-react';
import * as React from 'react';
import { DayPicker } from 'react-day-picker';

import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type CalendarProps = React.ComponentProps<typeof DayPicker>;

function CalendarChevron({ orientation }: { orientation?: string }) {
    return orientation === 'left' ? <ChevronLeft className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />;
}

function Calendar({ className, classNames, showOutsideDays = true, ...props }: CalendarProps) {
    return (
        <DayPicker
            showOutsideDays={showOutsideDays}
            className={cn('p-3', className)}
            classNames={{
                months: 'relative flex w-fit flex-col gap-4 sm:flex-row',
                month: 'space-y-4',
                month_caption: 'flex justify-center pt-1 h-7 items-center',
                caption_label: 'text-sm font-medium capitalize',
                nav: 'absolute inset-x-1 top-1 z-10 flex items-center justify-between',
                button_previous: cn(buttonVariants({ variant: 'outline' }), 'h-7 w-7 bg-transparent p-0 opacity-50 hover:opacity-100'),
                button_next: cn(buttonVariants({ variant: 'outline' }), 'h-7 w-7 bg-transparent p-0 opacity-50 hover:opacity-100'),
                month_grid: 'w-full border-collapse space-y-1',
                weekdays: 'flex',
                weekday: 'text-muted-foreground rounded-md w-9 font-normal text-[0.8rem]',
                week: 'flex w-full mt-2',
                day: 'relative h-9 w-9 p-0 text-center text-sm focus-within:z-20 aria-selected:bg-accent first:aria-selected:rounded-l-md last:aria-selected:rounded-r-md',
                day_button: cn(buttonVariants({ variant: 'ghost' }), 'h-9 w-9 border-0 p-0 font-normal'),
                range_start: 'rounded-l-md',
                range_end: 'rounded-r-md',
                selected:
                    '[&>button]:bg-primary [&>button]:text-primary-foreground [&>button]:hover:bg-primary [&>button]:hover:text-primary-foreground [&>button]:focus:bg-primary [&>button]:focus:text-primary-foreground',
                today: '[&:not([aria-selected])>button]:bg-accent [&:not([aria-selected])>button]:text-accent-foreground',
                outside: 'text-muted-foreground [&>button]:text-muted-foreground aria-selected:bg-accent/50',
                disabled: 'text-muted-foreground opacity-50',
                range_middle: '[&>button]:bg-accent! [&>button]:text-accent-foreground!',
                hidden: 'invisible',
                ...classNames,
            }}
            components={{ Chevron: CalendarChevron }}
            {...props}
        />
    );
}
Calendar.displayName = 'Calendar';

export { Calendar };
