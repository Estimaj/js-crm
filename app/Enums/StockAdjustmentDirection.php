<?php

namespace App\Enums;

/** Whether a manual stock adjustment adds to or takes from stock. */
enum StockAdjustmentDirection: string
{
    case Increase = 'increase';
    case Decrease = 'decrease';

    public function label(): string
    {
        return match ($this) {
            self::Increase => 'Aumentar stock',
            self::Decrease => 'Diminuir stock',
        };
    }
}
