import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Command, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { matchesClient } from '@/lib/client-search';
import type { ClientOption } from '@/types';
import { ChevronsUpDown } from 'lucide-react';
import { useState } from 'react';

// The value of the "+ Novo cliente" option. A new Client has no client_id yet.
export const NEW_CLIENT = 'new';

const NEW_CLIENT_LABEL = '+ Novo cliente';

// The "+ Novo cliente" button shown above the list while Clients match, styled like the rows below it.
const NEW_CLIENT_BUTTON = 'border-border hover:bg-accent hover:text-accent-foreground flex w-full items-center border-b px-3 py-2 text-left text-sm';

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
    const chosen = clientId === '' ? undefined : clients.find((c) => c.id === clientId);
    const matches = clients.filter((c) => matchesClient(c, search));

    // Opening or closing starts the search afresh, so the next opening shows the full list.
    const handleOpenChange = (next: boolean) => {
        setOpen(next);
        setSearch('');
    };

    const pick = (value: string) => {
        onPickClient(value);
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
                        {/* The list is filtered here, not by cmdk, so that accents and phone punctuation are ignored. */}
                        <Command shouldFilter={false}>
                            <CommandInput placeholder="Pesquisar cliente…" value={search} onValueChange={setSearch} />
                            {/* While Clients match, "+ Novo cliente" is this button, not a list row, so arrow keys and Enter cannot reach it and
                                Enter picks the Client that matched. It sits above the list, so it stays in view at phone width. Enter on the
                                focused button is stopped here, or cmdk would pick the highlighted Client instead. */}
                            {matches.length > 0 && (
                                <button
                                    type="button"
                                    className={NEW_CLIENT_BUTTON}
                                    onClick={() => pick(NEW_CLIENT)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.stopPropagation();
                                        }
                                    }}
                                >
                                    {NEW_CLIENT_LABEL}
                                </button>
                            )}
                            <CommandList>
                                {/* With no match, "+ Novo cliente" is the only row, so cmdk highlights it and Enter picks it. */}
                                {matches.length === 0 && (
                                    <CommandItem value={NEW_CLIENT} onSelect={() => pick(NEW_CLIENT)}>
                                        {NEW_CLIENT_LABEL}
                                    </CommandItem>
                                )}
                                {matches.map((c) => (
                                    <CommandItem key={c.id} value={`client-${c.id}`} onSelect={() => pick(String(c.id))}>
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
