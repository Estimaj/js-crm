<?php

namespace App\Support;

final class Phone
{
    /**
     * The digits of a phone, without spaces, dashes, brackets or an explicit +351 or 00351 prefix. A bare 351 is kept.
     */
    public static function digitsWithoutPrefix(string $phone): string
    {
        $signedDigits = (string) preg_replace('/[^\d+]/', '', $phone);

        if (str_starts_with($signedDigits, '+351')) {
            $signedDigits = substr($signedDigits, 4);
        } elseif (str_starts_with($signedDigits, '00351')) {
            $signedDigits = substr($signedDigits, 5);
        }

        return (string) preg_replace('/\D/', '', $signedDigits);
    }
}
