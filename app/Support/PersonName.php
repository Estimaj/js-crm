<?php

namespace App\Support;

use Illuminate\Support\Str;

final class PersonName
{
    /** A visible character that Str::ascii cannot map (CJK, emoji) is kept, so two different names stay different. */
    private const VISIBLE = '/[\p{L}\p{M}\p{N}\p{P}\p{S}]/u';

    /**
     * The name trimmed, with runs of spaces collapsed to one, without accents and in lower case, so two names compare
     * the same whatever their case, accents and spacing. The accents go first, as combining marks, so a mark removed
     * from between two spaces does not leave a double space. Str::ascii then maps each other character to its closest
     * ASCII letters. It also spells out a few letters, such as ß as ss, which client names do not use. It drops the
     * characters it cannot map, so those are kept as they are: 王 Silva and 张 Silva stay two different names.
     */
    public static function folded(string $name): string
    {
        $unmarked = (string) preg_replace('/\p{Mn}/u', '', $name);

        $replacements = [];
        foreach (array_unique(mb_str_split($unmarked)) as $character) {
            if (preg_match('/\A[\x20-\x7E]\z/', $character) === 1) {
                continue;
            }

            $ascii = Str::ascii($character);
            $replacements[$character] = $ascii === '' && preg_match(self::VISIBLE, $character) === 1 ? $character : $ascii;
        }

        $spaced = trim((string) preg_replace('/\s+/u', ' ', strtr($unmarked, $replacements)));

        return Str::lower($spaced);
    }
}
