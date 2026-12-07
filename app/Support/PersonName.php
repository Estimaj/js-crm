<?php

namespace App\Support;

use Illuminate\Support\Str;
use Normalizer;

final class PersonName
{
    /**
     * The name without accents, in lower case and with its spaces trimmed and collapsed to one, so two names compare
     * the same whatever their case, accents and spacing. Only the accents go: the name is decomposed, and its combining
     * marks removed, the same fold the Cliente picker applies in resources/js/lib/client-search.ts. The spacing is
     * tidied last, so a mark removed from between two spaces does not leave a double space.
     */
    public static function folded(string $name): string
    {
        $withoutAccents = (string) preg_replace('/\p{Mn}/u', '', (string) Normalizer::normalize($name, Normalizer::FORM_D));
        $spaced = trim((string) preg_replace('/\s+/u', ' ', $withoutAccents));

        return Str::lower($spaced);
    }
}
