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
    public function check(?string $name, ?string $phone): array
    {
        $typedName = $name === null ? '' : PersonName::folded($name);
        $typedPhone = $phone === null ? '' : Phone::normalised($phone);

        $clients = Client::query()->get(['name', 'phone']);

        return [
            'name' => $typedName !== '' && $clients->contains(fn (Client $client) => PersonName::folded($client->name) === $typedName),
            'phone' => $this->hasEnoughDigits($typedPhone)
                && $clients->contains(fn (Client $client) => $client->phone !== null && Phone::normalised($client->phone) === $typedPhone),
        ];
    }

    private function hasEnoughDigits(string $phone): bool
    {
        return strlen((string) preg_replace('/\D/', '', $phone)) >= self::MIN_PHONE_DIGITS;
    }
}
