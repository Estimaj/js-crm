<?php

namespace App\Support;

final class Phone
{
    /**
     * The phone without its spaces, dashes and brackets, and without an explicit +351 or 00351 prefix. A bare 351 is
     * kept. Every other character is kept too, so a dot or a letter stops a phone matching the same digits without it.
     */
    public static function normalised(string $phone): string
    {
        $withoutSeparators = (string) preg_replace('/[\s\p{Zs}\p{Pd}\p{Ps}\p{Pe}]/u', '', $phone);

        if (str_starts_with($withoutSeparators, '+351')) {
            return substr($withoutSeparators, 4);
        }

        if (str_starts_with($withoutSeparators, '00351')) {
            return substr($withoutSeparators, 5);
        }

        return $withoutSeparators;
    }
}
