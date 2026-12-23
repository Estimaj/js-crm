import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Command, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { matchesOption, type SelectOption } from '@/lib/option-search';
import { cn } from '@/lib/utils';
import { Check, ChevronsUpDown } from 'lucide-react';
import { type ReactNode, useLayoutEffect, useRef, useState } from 'react';

// The cmdk value of the optional action row. Option rows are prefixed, so the two never collide.
const ACTION_ROW = 'action';

// The cmdk value of an option's row.
const optionRow = (option: SelectOption) => `option-${option.value}`;

// Keys that move the highlight on purpose, so the highlight may then rest on the action row.
const MOVING_KEYS = ['ArrowUp', 'ArrowDown', 'Home', 'End'];

// A row listed before the options, such as "+ Novo cliente". Picking it does not change the value: the field's owner decides what it does.
export interface SelectAction {
    label: string;
    // Whether the action is what the field currently holds. Its row then carries the check and the closed field shows its label.
    chosen: boolean;
    // Called with the search text, without the spaces around it.
    onSelect: (typed: string) => void;
}

// The one searchable select for fields that pick one record from a list. Staff type part of the text shown to narrow the list (see
// matchesOption), move with the arrow keys, pick with Enter or the pointer, and close with Escape without changing the value. The list opens with the
// search focused, as wide as the field. A required field blocks submit through the browser's own check, as a native required select does.
export default function SearchableSelect({
    id,
    options,
    value,
    onChange,
    required = false,
    error,
    placeholder,
    emptyText,
    label,
    renderOption,
    action,
}: {
    id?: string;
    options: SelectOption[];
    // The value of the chosen option, or '' when none is chosen.
    value: string;
    onChange: (value: string) => void;
    required?: boolean;
    error?: string;
    // Shown on the closed field while nothing is chosen, and in the search box.
    placeholder: string;
    // Shown when the search matches no option, and when the list has no option at all.
    emptyText: string;
    // The accessible label of the field.
    label: string;
    // How an option reads in the list and on the closed field. It shows the option's label when left out.
    renderOption?: (option: SelectOption) => ReactNode;
    action?: SelectAction;
}) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    // The highlighted row, held here so that the highlight can be steered away from cmdk's own first row (see handleHighlight).
    const [highlight, setHighlight] = useState('');
    // True once Staff move the highlight with the keyboard or the pointer.
    const staffMovedRef = useRef(false);
    // The row to highlight once cmdk's first row has rendered as the highlight (see handleHighlight).
    const rowAfterFirstRef = useRef<string | null>(null);
    const chosen = value === '' ? undefined : options.find((o) => o.value === value);
    const matches = options.filter((o) => matchesOption(o, search));
    // The text the action row is picked with, without the spaces around it.
    const typed = search.trim();
    const show = (option: SelectOption) => (renderOption ? renderOption(option) : option.label);

    // The row the highlight rests on when the list opens or the search changes. With nothing typed it is the row already chosen, so that Enter
    // keeps it; with no row chosen it is the first option, or no row when there is an action row, so that Enter picks nothing instead of the
    // action. Once Staff type, it is the first option the search matches, or the action row when none does.
    const defaultRow = (query: string) => {
        if (query === '') {
            if (action?.chosen) {
                return ACTION_ROW;
            }

            if (chosen) {
                return optionRow(chosen);
            }

            const first = options[0];

            return action || !first ? '' : optionRow(first);
        }

        const first = options.find((o) => matchesOption(o, query));

        if (first) {
            return optionRow(first);
        }

        return action ? ACTION_ROW : '';
    };

    // The row cmdk highlights by itself whenever the search changes: its first row.
    const firstRow = () => {
        if (action) {
            return ACTION_ROW;
        }

        return matches[0] ? optionRow(matches[0]) : '';
    };

    // cmdk highlights its first row whenever the search changes. Instead the highlight goes to the row the search rests on, so Enter picks what
    // the search found or offers, keeps the chosen option, or picks nothing when none applies. Staff can still reach the action row with the arrow keys.
    //
    // cmdk can call this more than once in the same render pass (CommandItems mounting and unmounting as the matches change can each schedule
    // their own call), so only the branch that schedules a swap may leave rowAfterFirstRef set: every other exit clears it, or a swap scheduled
    // by an earlier call in the same pass, superseded before the layout effect below ever ran, would linger to be wrongly applied later.
    const handleHighlight = (next: string) => {
        const rest = defaultRow(search);

        if (next !== '' && next === firstRow() && rest !== next && !staffMovedRef.current) {
            if (highlight === next) {
                rowAfterFirstRef.current = null;
                setHighlight(rest);
                return;
            }

            // Show cmdk's first row first, then the resting row once that has rendered. cmdk only takes a new value when the highlight
            // changes, so going through its first row makes cmdk pick up the resting row even when it was already highlighted.
            rowAfterFirstRef.current = rest;
            setHighlight(next);
            return;
        }

        rowAfterFirstRef.current = null;
        setHighlight(next);
    };

    // Runs before paint, once cmdk's first row has rendered as the highlight.
    useLayoutEffect(() => {
        if (rowAfterFirstRef.current !== null) {
            const row = rowAfterFirstRef.current;
            rowAfterFirstRef.current = null;
            setHighlight(row);
        }
    }, [highlight]);

    // Starts the search afresh with this query, highlighting the row it rests on. Cancels a highlight swap left pending by handleHighlight: with
    // the swap's target row equal to the highlight it was about to replace (same option chosen before and after, say), the layout effect above
    // never runs to consume it, so a later unrelated highlight change would otherwise pick it up and show a stale row.
    const startSearch = (query: string) => {
        rowAfterFirstRef.current = null;
        setSearch(query);
        staffMovedRef.current = false;
        setHighlight(defaultRow(query));
    };

    // Opening or closing starts the search afresh, so the next opening shows the full list.
    const handleOpenChange = (next: boolean) => {
        setOpen(next);
        startSearch('');
    };

    // Picking the option already chosen changes nothing, so the field's owner is not told again.
    const pickOption = (picked: string) => {
        if (picked !== value) {
            onChange(picked);
        }

        handleOpenChange(false);
    };

    const pickAction = () => {
        action?.onSelect(typed);
        handleOpenChange(false);
    };

    return (
        <>
            <div className="relative">
                <Popover open={open} onOpenChange={handleOpenChange}>
                    <PopoverTrigger asChild>
                        <Button
                            id={id}
                            type="button"
                            variant="outline"
                            role="combobox"
                            aria-label={label}
                            aria-expanded={open}
                            className="h-9 w-full justify-between px-2.5 font-normal"
                        >
                            <span className="min-w-0 truncate">
                                {action?.chosen ? action.label : chosen ? show(chosen) : <span className="text-muted-foreground">{placeholder}</span>}
                            </span>
                            <ChevronsUpDown className="text-muted-foreground size-4 shrink-0" />
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent aria-label={label} align="start" className="w-[var(--radix-popover-trigger-width)] p-0">
                        {/* The list is filtered here, not by cmdk, so that accents and phone punctuation are ignored. The action row, when there is
                            one, is the first row, reached with the arrow keys. vimBindings is off, so Ctrl+N, Ctrl+P, Ctrl+J and Ctrl+K do not move the highlight. */}
                        <Command
                            shouldFilter={false}
                            vimBindings={false}
                            value={highlight}
                            onValueChange={handleHighlight}
                            onKeyDown={(e) => {
                                if (MOVING_KEYS.includes(e.key)) {
                                    staffMovedRef.current = true;
                                }
                            }}
                            onPointerMove={() => {
                                staffMovedRef.current = true;
                            }}
                        >
                            <CommandInput placeholder={placeholder} value={search} onValueChange={startSearch} />
                            <CommandList>
                                {action && (
                                    <CommandItem value={ACTION_ROW} onSelect={pickAction}>
                                        {action.label}
                                        <Check className={cn('ml-auto size-4', action.chosen ? 'opacity-100' : 'opacity-0')} />
                                    </CommandItem>
                                )}
                                {matches.map((o) => (
                                    <CommandItem key={o.value} value={optionRow(o)} onSelect={() => pickOption(o.value)}>
                                        {show(o)}
                                        <Check className={cn('ml-auto size-4', o.value === value ? 'opacity-100' : 'opacity-0')} />
                                    </CommandItem>
                                ))}
                            </CommandList>
                            {matches.length === 0 && (search !== '' || !action) && (
                                <p className="text-muted-foreground py-6 text-center text-sm">{emptyText}</p>
                            )}
                        </Command>
                    </PopoverContent>
                </Popover>
                {required && (
                    // The browser's own required check. An empty value blocks submit and the browser says so at this input, which sits under the field.
                    <input
                        tabIndex={-1}
                        aria-hidden
                        required
                        value={value}
                        onChange={() => undefined}
                        className="pointer-events-none absolute inset-x-0 bottom-0 h-px w-full opacity-0"
                    />
                )}
            </div>
            <InputError message={error} />
        </>
    );
}
