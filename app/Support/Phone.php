<?php

namespace App\Support;

final class Phone
{
    /**
     * The phone as its digits only: spaces, dashes, dots, brackets and every other character go. An explicit +351 or
     * 00351 prefix is removed before that, so the number after it is kept. A bare 351 is kept.
     */
    public static function normalised(string $phone): string
    {
        $signsAndDigits = (string) preg_replace('/[^\d+]/', '', $phone);

        if (str_starts_with($signsAndDigits, '+351')) {
            $signsAndDigits = substr($signsAndDigits, 4);
        } elseif (str_starts_with($signsAndDigits, '00351')) {
            $signsAndDigits = substr($signsAndDigits, 5);
        }

        return (string) preg_replace('/\D/', '', $signsAndDigits);
    }
}
