import DuplicateClientWarning from '@/components/duplicate-client-warning';
import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Command, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { DuplicateCheck } from '@/hooks/use-duplicate-client-check';
import { matchesClient } from '@/lib/client-search';
import { cn } from '@/lib/utils';
import type { ClientOption } from '@/types';
import { Check, ChevronsUpDown } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';

// The value of the "+ Novo cliente" option. A new Client has no client_id yet.
const NEW_CLIENT = 'new';

const NEW_CLIENT_LABEL = '+ Novo cliente';

// The cmdk value of a Client row.
const clientRow = (client: ClientOption) => `client-${client.id}`;

// Keys that move the highlight on purpose, so the highlight may then rest on "+ Novo cliente".
const MOVING_KEYS = ['ArrowUp', 'ArrowDown', 'Home', 'End'];

// A Client as the Cliente field lists it: the name, then the phone when there is one.
function ClientLabel({ client }: { client: ClientOption }) {
    return (
        <>
            {client.name}
            {client.phone && <span className="text-muted-foreground"> · {client.phone}</span>}
        </>
    );
}

// The Cliente field of the Appointment dialog: the Client to book for, and the name and phone of a new Client when "+ Novo cliente" is chosen. Picking "+ Novo cliente" fills them from the search text: the text is the name, or the phone when it is only digits. Staff type part of a name or phone to narrow the list. The new-Client fields warn when they match an active Client (duplicates).
export default function ClientField({
    clients,
    clientId,
    newClient,
    newClientName,
    newClientPhone,
    errors,
    duplicates,
    onPickClient,
    onPickNewClient,
    onNewClientName,
    onNewClientPhone,
}: {
    clients: ClientOption[];
    clientId: number | '';
    newClient: boolean;
    newClientName: string;
    newClientPhone: string;
    errors: { client_id?: string; new_client_name?: string; new_client_phone?: string };
    duplicates: DuplicateCheck;
    onPickClient: (value: string) => void;
    onPickNewClient: (typed: string) => void;
    onNewClientName: (value: string) => void;
    onNewClientPhone: (value: string) => void;
}) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    // The highlighted row, held here so that the highlight can be steered away from "+ Novo cliente" (see handleHighlight).
    const [highlight, setHighlight] = useState('');
    // True once Staff move the highlight with the keyboard or the pointer.
    const staffMovedRef = useRef(false);
    // The row to highlight once "+ Novo cliente" has rendered as the highlight (see handleHighlight).
    const rowAfterNewClientRef = useRef<string | null>(null);
    const chosen = clientId === '' ? undefined : clients.find((c) => c.id === clientId);
    const matches = clients.filter((c) => matchesClient(c, search));
    // The text "+ Novo cliente" fills the new Client from, without the spaces around it.
    const typedName = search.trim();

    // The row the highlight rests on when the list opens or the search changes. With nothing typed it is the row already chosen, so that
    // Enter keeps it, or no row when no Client is chosen, so that Enter picks nothing. Once Staff type, it is the first Client the search
    // matches, or "+ Novo cliente" when none does.
    const defaultRow = (query: string) => {
        if (query === '' && newClient) {
            return NEW_CLIENT;
        }

        if (query === '' && chosen) {
            return clientRow(chosen);
        }

        if (query === '') {
            return '';
        }

        const first = clients.find((c) => matchesClient(c, query));

        if (first) {
            return clientRow(first);
        }

        return NEW_CLIENT;
    };

    // cmdk highlights its first row, "+ Novo cliente", whenever the search changes. Instead the highlight goes to the row the search rests on, so
    // Enter picks what the search found or offers, keeps the chosen Client, or picks nothing when neither applies. Staff can still reach "+ Novo cliente" with the arrow keys.
    const handleHighlight = (value: string) => {
        const rest = defaultRow(search);

        if (value === NEW_CLIENT && rest !== NEW_CLIENT && !staffMovedRef.current) {
            if (highlight === NEW_CLIENT) {
                setHighlight(rest);
                return;
            }

            // Show "+ Novo cliente" first, then the resting row once that has rendered. cmdk only takes a new value when the highlight
            // changes, so going through "+ Novo cliente" makes cmdk pick up the resting row even when it was already highlighted.
            rowAfterNewClientRef.current = rest;
            setHighlight(NEW_CLIENT);
            return;
        }

        setHighlight(value);
    };

    // Runs before paint, once the "+ Novo cliente" highlight has rendered.
    useLayoutEffect(() => {
        if (rowAfterNewClientRef.current !== null) {
            const row = rowAfterNewClientRef.current;
            rowAfterNewClientRef.current = null;
            setHighlight(row);
        }
    }, [highlight]);

    // Starts the search afresh with this query, highlighting the row it rests on.
    const startSearch = (query: string) => {
        setSearch(query);
        staffMovedRef.current = false;
        setHighlight(defaultRow(query));
    };

    // Opening or closing starts the search afresh, so the next opening shows the full list.
    const handleOpenChange = (next: boolean) => {
        setOpen(next);
        startSearch('');
    };

    // The row already chosen. Picking it again changes nothing, because the dialog would refill the price, duration and colour formula again,
    // and would overwrite what Staff typed in the new-Client fields.
    const chosenValue = newClient ? NEW_CLIENT : String(clientId);
    const newClientFilled = newClientName !== '' || newClientPhone !== '';

    const pick = (value: string) => {
        // The empty list opens with "+ Novo cliente" chosen, before anything is typed. With its fields still blank, a search that has text
        // fills them when the row is picked, so that case is not treated as the chosen row.
        const fillsBlankNewClient = value === NEW_CLIENT && newClient && !newClientFilled && typedName !== '';

        if (value !== chosenValue || fillsBlankNewClient) {
            if (value === NEW_CLIENT) {
                onPickNewClient(typedName);
            } else {
                onPickClient(value);
            }
        }

        handleOpenChange(false);
    };

    return (
        <>
            <FormField label="Cliente" htmlFor="client" className="sm:col-span-2">
                <Popover open={open} onOpenChange={handleOpenChange}>
                    <PopoverTrigger asChild>
                        <Button
                            id="client"
                            type="button"
                            variant="outline"
                            role="combobox"
                            aria-expanded={open}
                            className="h-9 w-full justify-between px-3 font-normal"
                        >
                            <span className="min-w-0 truncate">
                                {newClient ? (
                                    NEW_CLIENT_LABEL
                                ) : chosen ? (
                                    <ClientLabel client={chosen} />
                                ) : (
                                    <span className="text-muted-foreground">Pesquisar cliente…</span>
                                )}
                            </span>
                            <ChevronsUpDown className="text-muted-foreground size-4 shrink-0" />
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent align="start" className="w-[var(--radix-popover-trigger-width)] p-0">
                        {/* The list is filtered here, not by cmdk, so that accents and phone punctuation are ignored. "+ Novo cliente" is the first
                            row, reached with the arrow keys. vimBindings is off, so Ctrl+N, Ctrl+P, Ctrl+J and Ctrl+K do not move the highlight. */}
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
                            <CommandInput placeholder="Pesquisar cliente…" value={search} onValueChange={startSearch} />
                            <CommandList>
                                <CommandItem value={NEW_CLIENT} onSelect={() => pick(NEW_CLIENT)}>
                                    {NEW_CLIENT_LABEL}
                                    <Check className={cn('ml-auto size-4', newClient ? 'opacity-100' : 'opacity-0')} />
                                </CommandItem>
                                {matches.map((c) => (
                                    <CommandItem key={c.id} value={clientRow(c)} onSelect={() => pick(String(c.id))}>
                                        <ClientLabel client={c} />
                                        <Check className={cn('ml-auto size-4', !newClient && c.id === clientId ? 'opacity-100' : 'opacity-0')} />
                                    </CommandItem>
                                ))}
                            </CommandList>
                            {search !== '' && matches.length === 0 && (
                                <p className="text-muted-foreground py-6 text-center text-sm">Nenhum cliente encontrado.</p>
                            )}
                        </Command>
                    </PopoverContent>
                </Popover>
                <InputError message={errors.client_id} />
            </FormField>

            {newClient && (
                <>
                    {/* content-start keeps the rows of each field at the top of its cell. Without it, the Nome field's error row
                        stretches the Telefone field's rows and moves its input down. */}
                    <FormField label="Nome do novo cliente" htmlFor="new_client_name" className="content-start">
                        <Input
                            id="new_client_name"
                            value={newClientName}
                            onChange={(e) => {
                                onNewClientName(e.target.value);
                                duplicates.markChanged('name');
                            }}
                            onBlur={(e) => duplicates.leftField('name', e.target.value)}
                        />
                        {errors.new_client_name ? (
                            <InputError message={errors.new_client_name} />
                        ) : (
                            <DuplicateClientWarning show={duplicates.flags.name} />
                        )}
                    </FormField>
                    <FormField label="Telefone" htmlFor="new_client_phone" className="content-start">
                        <Input
                            id="new_client_phone"
                            value={newClientPhone}
                            onChange={(e) => {
                                onNewClientPhone(e.target.value);
                                duplicates.markChanged('phone');
                            }}
                            onBlur={(e) => duplicates.leftField('phone', e.target.value)}
                        />
                        {errors.new_client_phone ? (
                            <InputError message={errors.new_client_phone} />
                        ) : (
                            <DuplicateClientWarning show={duplicates.flags.phone} />
                        )}
                    </FormField>
                </>
            )}
        </>
    );
}
