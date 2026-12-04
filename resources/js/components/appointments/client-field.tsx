import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Command, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { matchesClient } from '@/lib/client-search';
import type { ClientOption } from '@/types';
import { ChevronsUpDown } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';

// The value of the "+ Novo cliente" option. A new Client has no client_id yet.
export const NEW_CLIENT = 'new';

const NEW_CLIENT_LABEL = '+ Novo cliente';

// The cmdk value of a Client row.
const clientRow = (client: ClientOption) => `client-${client.id}`;

// The row highlighted when the list opens or the search changes: the first matching Client, or "+ Novo cliente" when nothing matches.
const defaultRow = (matches: ClientOption[]) => (matches.length > 0 ? clientRow(matches[0]) : NEW_CLIENT);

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

// The Cliente field of the Appointment dialog: the Client to book for, and the name and phone of a new Client when "+ Novo cliente" is chosen. Staff type part of a name or phone to narrow the list.
export default function ClientField({
    clients,
    clientId,
    newClient,
    newClientName,
    newClientPhone,
    errors,
    onPickClient,
    onNewClientName,
    onNewClientPhone,
}: {
    clients: ClientOption[];
    clientId: number | '';
    newClient: boolean;
    newClientName: string;
    newClientPhone: string;
    errors: { client_id?: string; new_client_name?: string; new_client_phone?: string };
    onPickClient: (value: string) => void;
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

    // cmdk highlights the first row of the list whenever the search changes, and "+ Novo cliente" is that first row. While Clients match,
    // the highlight goes to the first Client instead, so Enter picks what the search found. Staff can still reach "+ Novo cliente" with the arrow keys.
    const handleHighlight = (value: string) => {
        if (value === NEW_CLIENT && matches.length > 0 && !staffMovedRef.current) {
            const first = clientRow(matches[0]);

            if (highlight === NEW_CLIENT) {
                setHighlight(first);
                return;
            }

            // Show "+ Novo cliente" first, then the first Client once that has rendered. cmdk only takes a new value when the highlight
            // changes, so going through "+ Novo cliente" makes cmdk pick up the first Client even when it was already highlighted.
            rowAfterNewClientRef.current = first;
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

    // Starts the search afresh with this query, highlighting the first Client it matches, or "+ Novo cliente" when none does.
    const startSearch = (query: string) => {
        setSearch(query);
        staffMovedRef.current = false;
        setHighlight(defaultRow(clients.filter((c) => matchesClient(c, query))));
    };

    // Opening or closing starts the search afresh, so the next opening shows the full list.
    const handleOpenChange = (next: boolean) => {
        setOpen(next);
        startSearch('');
    };

    // The row already chosen. Picking it again changes nothing, because the dialog would refill the price, duration and colour formula.
    const chosenValue = newClient ? NEW_CLIENT : String(clientId);

    const pick = (value: string) => {
        if (value !== chosenValue) {
            onPickClient(value);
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
                            row, reached with the arrow keys. */}
                        <Command
                            shouldFilter={false}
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
                                </CommandItem>
                                {matches.map((c) => (
                                    <CommandItem key={c.id} value={clientRow(c)} onSelect={() => pick(String(c.id))}>
                                        <ClientLabel client={c} />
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
                    <FormField label="Nome do novo cliente" htmlFor="new_client_name">
                        <Input id="new_client_name" value={newClientName} onChange={(e) => onNewClientName(e.target.value)} />
                        <InputError message={errors.new_client_name} />
                    </FormField>
                    <FormField label="Telefone" htmlFor="new_client_phone">
                        <Input id="new_client_phone" value={newClientPhone} onChange={(e) => onNewClientPhone(e.target.value)} />
                        <InputError message={errors.new_client_phone} />
                    </FormField>
                </>
            )}
        </>
    );
}
