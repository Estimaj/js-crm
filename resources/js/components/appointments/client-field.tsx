import DuplicateClientWarning from '@/components/duplicate-client-warning';
import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import SearchableSelect from '@/components/searchable-select';
import { Input } from '@/components/ui/input';
import type { DuplicateCheck } from '@/hooks/use-duplicate-client-check';
import type { SelectOption } from '@/lib/option-search';
import type { ClientOption } from '@/types';

const NEW_CLIENT_LABEL = '+ Novo cliente';

// A Client as the Cliente field lists it. The phone is the option's extra text, used only for matching by its digits; ClientLabel shows it
// from the Client itself.
const clientOption = (client: ClientOption): SelectOption => ({ value: String(client.id), label: client.name, extra: client.phone ?? undefined });

function ClientLabel({ option, phone }: { option: SelectOption; phone: string | null | undefined }) {
    return (
        <>
            {option.label}
            {phone && <span className="text-muted-foreground"> · {phone}</span>}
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
    const phoneOf = new Map(clients.map((client) => [String(client.id), client.phone]));
    const newClientFilled = newClientName !== '' || newClientPhone !== '';

    // "+ Novo cliente" already chosen: picking it again changes nothing, because the dialog would refill the price, duration and colour formula
    // again, and would overwrite what Staff typed in the new-Client fields. The empty list opens with it chosen, before anything is typed. With
    // its fields still blank, a search that has text fills them when the row is picked, so that case is not treated as the chosen row.
    const pickNewClient = (typed: string) => {
        if (!newClient || (!newClientFilled && typed !== '')) {
            onPickNewClient(typed);
        }
    };

    return (
        <>
            <FormField label="Cliente" htmlFor="client" className="sm:col-span-2">
                <SearchableSelect
                    id="client"
                    options={clients.map(clientOption)}
                    value={newClient || clientId === '' ? '' : String(clientId)}
                    onChange={onPickClient}
                    error={errors.client_id}
                    placeholder="Pesquisar cliente…"
                    emptyText="Nenhum cliente encontrado."
                    label="Cliente"
                    renderOption={(option) => <ClientLabel option={option} phone={phoneOf.get(option.value)} />}
                    action={{ label: NEW_CLIENT_LABEL, chosen: newClient, onSelect: pickNewClient }}
                />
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
