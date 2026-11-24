<?php

namespace App\Support;

final class Rounding
{
    /**
     * Rounds to a whole number, halves away from zero (PHP's default).
     */
    public static function halfUp(int|float $value): int
    {
        return (int) round($value);
    }
}
