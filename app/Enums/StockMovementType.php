<?php

namespace App\Enums;

/** The kind of a stock movement. The values match the stock_movements.type column (ADR 0003). */
enum StockMovementType: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Inbound => 'Entrada',
            self::Outbound => 'Saída',
            self::Adjustment => 'Ajuste',
            self::Reversal => 'Reversão',
        };
    }
}
