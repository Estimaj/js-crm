<?php

namespace App\Support;

final class PersonName
{
    /**
     * The name trimmed, with runs of spaces collapsed to one, without accents and in lower case, so two names compare
     * the same whatever their case, accents and spacing. This is the PHP twin of foldSearch in
     * resources/js/lib/client-search.ts, which the Cliente field's search uses: both split accents off with Unicode
     * decomposition and leave letters such as ø, ß and ł alone.
     */
    public static function folded(string $name): string
    {
        $spaced = trim((string) preg_replace('/\s+/u', ' ', $name));
        $decomposed = (string) \Normalizer::normalize($spaced, \Normalizer::FORM_D);

        return mb_strtolower((string) preg_replace('/\p{Mn}/u', '', $decomposed));
    }
}
