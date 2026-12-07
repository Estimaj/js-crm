<?php

namespace App\Support;

use Illuminate\Support\Str;

final class PersonName
{
    /**
     * The name trimmed, with runs of spaces collapsed to one, without accents and in lower case, so two names compare
     * the same whatever their case, accents and spacing. This is the PHP twin of foldSearch in
     * resources/js/lib/client-search.ts, which the Cliente field's search uses. The two differ on letters such as ø and
     * ß (see docs/tech-debt.md).
     */
    public static function folded(string $name): string
    {
        $spaced = trim((string) preg_replace('/\s+/u', ' ', $name));

        return mb_strtolower(Str::ascii($spaced));
    }
}
