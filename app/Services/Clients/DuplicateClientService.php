<?php

namespace App\Services\Clients;

use App\Models\Client;
use Illuminate\Support\Str;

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
        $typedName = $name === null ? '' : $this->foldName($name);
        $typedPhone = $phone === null ? '' : $this->phoneDigits($phone);

        $clients = Client::query()
            ->when($excludeClientId !== null, fn ($query) => $query->whereKeyNot($excludeClientId))
            ->get(['name', 'phone']);

        return [
            'name' => $typedName !== '' && $clients->contains(fn (Client $client) => $this->foldName($client->name) === $typedName),
            'phone' => strlen($typedPhone) >= self::MIN_PHONE_DIGITS
                && $clients->contains(fn (Client $client) => $client->phone !== null && $this->phoneDigits($client->phone) === $typedPhone),
        ];
    }

    /**
     * Trimmed, with runs of spaces collapsed to one, without accents and in lower case.
     */
    private function foldName(string $name): string
    {
        $spaced = trim((string) preg_replace('/\s+/u', ' ', $name));

        return mb_strtolower(Str::ascii($spaced));
    }

    /**
     * The digits of a phone, without spaces, dashes, brackets or an explicit +351 or 00351 prefix. A bare 351 is kept.
     */
    private function phoneDigits(string $phone): string
    {
        $kept = (string) preg_replace('/[^\d+]/', '', $phone);

        if (str_starts_with($kept, '+351')) {
            $kept = substr($kept, 4);
        } elseif (str_starts_with($kept, '00351')) {
            $kept = substr($kept, 5);
        }

        return (string) preg_replace('/\D/', '', $kept);
    }
}
