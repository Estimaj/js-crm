<?php

namespace App\Support;

use Illuminate\Support\Str;

final class PersonName
{
    /**
     * The name trimmed, with runs of spaces collapsed to one, without accents and in lower case, so two names compare
     * the same whatever their case, accents and spacing. Str::ascii removes the accents. It also spells out a few
     * letters, such as ß as ss, which client names do not use. The spacing is tidied after the accents go, so a mark
     * removed from between two spaces does not leave a double space.
     */
    public static function folded(string $name): string
    {
        $ascii = Str::ascii($name);
        $spaced = trim((string) preg_replace('/\s+/u', ' ', $ascii));

        return Str::lower($spaced);
    }
}
