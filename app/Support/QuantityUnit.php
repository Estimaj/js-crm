<?php

namespace App\Support;

/**
 * The units a Product's quantities are kept in. The values match the
 * products.unit column.
 */
enum QuantityUnit: string
{
    case Grams = 'g';
    case Millilitres = 'ml';
    case Units = 'unit';

    public function label(): string
    {
        return match ($this) {
            self::Grams => 'g',
            self::Millilitres => 'ml',
            self::Units => 'un',
        };
    }

    /**
     * The larger unit shown from 1000 of the base unit onwards, or null when
     * the unit is not converted.
     */
    public function largerLabel(): ?string
    {
        return match ($this) {
            self::Grams => 'kg',
            self::Millilitres => 'l',
            self::Units => null,
        };
    }
}
