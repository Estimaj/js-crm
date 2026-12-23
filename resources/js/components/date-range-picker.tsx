import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { formatRange, parseIso, quickPicks, toIso, todayIso, type DateRange } from '@/lib/date-range';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { type DateRange as CalendarRange } from 'react-day-picker';
import { pt } from 'react-day-picker/locale';

/**
 * Picks a period: six quick picks, or a custom start and end in the calendar.
 * The chosen range shows in PT-PT form on the trigger. The parent owns the value.
 */
export function DateRangePicker({ value, onChange }: { value: DateRange; onChange: (range: DateRange) => void }) {
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<CalendarRange | undefined>(undefined);

    const choose = (range: DateRange) => {
        setOpen(false);
        setDraft(undefined);
        onChange(range);
    };

    const select = (picked: CalendarRange | undefined) => {
        setDraft(picked);

        if (picked?.from && picked.to) {
            choose({ from: toIso(picked.from), to: toIso(picked.to) });
        }
    };

    const shown = draft ?? { from: parseIso(value.from), to: parseIso(value.to) };

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setDraft(undefined);
            }}
        >
            <PopoverTrigger asChild>
                <Button variant="outline" aria-label="Escolher período">
                    <CalendarDays />
                    {formatRange(value)}
                </Button>
            </PopoverTrigger>
            <PopoverContent aria-label="Escolher período" align="end" className="w-auto max-w-[calc(100vw-1rem)] p-0">
                <div className="flex flex-col sm:flex-row">
                    {/* Phones: a 2x3 grid above the calendar. From sm up: a vertical list beside it. */}
                    <div className="grid grid-cols-2 gap-1 border-b p-3 sm:flex sm:w-44 sm:flex-col sm:border-r sm:border-b-0">
                        {quickPicks.map((pick) => (
                            <Button key={pick.key} variant="ghost" size="sm" className="justify-start" onClick={() => choose(pick.range(todayIso()))}>
                                {pick.label}
                            </Button>
                        ))}
                    </div>
                    <Calendar
                        mode="range"
                        locale={pt}
                        weekStartsOn={1}
                        defaultMonth={shown.from}
                        selected={shown}
                        onSelect={(range, day) => {
                            // A click while a finished range is shown starts a new range from that day.
                            select(draft ? range : { from: day, to: undefined });
                        }}
                    />
                </div>
            </PopoverContent>
        </Popover>
    );
}
