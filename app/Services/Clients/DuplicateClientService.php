<?php

namespace App\Services\Clients;

use App\Models\Client;
use App\Support\PersonName;
use App\Support\Phone;

/**
 * Whether an active Client already has the name, or the phone, that the staff member typed.
 * It only answers the two flags and never says which Client matched.
 */
final class DuplicateClientService
{
    /** A typed phone with fewer digits than this is not checked, so a half-typed number stays quiet. */
    private const MIN_PHONE_DIGITS = 9;

    /**
     * @return array{name: bool, phone: bool}
     */
    public function check(?string $name, ?string $phone, ?int $excludeClientId = null): array
    {
        $typedName = $name === null ? '' : PersonName::folded($name);
        $typedPhone = $phone === null ? '' : Phone::digitsWithoutPrefix($phone);

        $clients = Client::query()
            ->when($excludeClientId !== null, fn ($query) => $query->whereKeyNot($excludeClientId))
            ->get(['name', 'phone']);

        return [
            'name' => $typedName !== '' && $clients->contains(fn (Client $client) => PersonName::folded($client->name) === $typedName),
            'phone' => strlen($typedPhone) >= self::MIN_PHONE_DIGITS
                && $clients->contains(fn (Client $client) => $client->phone !== null && Phone::digitsWithoutPrefix($client->phone) === $typedPhone),
        ];
    }
}
