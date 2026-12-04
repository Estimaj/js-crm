import { FormField } from '@/components/form-card';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { selectClass } from '@/lib/select-class';
import type { ClientOption } from '@/types';

// The value of the "+ Novo cliente" option. A new Client has no client_id yet.
export const NEW_CLIENT = 'new';

// The Cliente field of the Appointment dialog: the Client to book for, and the name and phone of a new Client when "+ Novo cliente" is chosen.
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
    return (
        <>
            <FormField label="Cliente" htmlFor="client" className="sm:col-span-2">
                <select
                    id="client"
                    className={selectClass}
                    value={clientId === '' ? (newClient ? NEW_CLIENT : '') : clientId}
                    onChange={(e) => onPickClient(e.target.value)}
                >
                    <option value="">Escolher cliente</option>
                    <option value={NEW_CLIENT}>+ Novo cliente</option>
                    {clients.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                            {c.phone ? ` · ${c.phone}` : ''}
                        </option>
                    ))}
                </select>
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
