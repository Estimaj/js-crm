<?php

namespace App\Enums;

/** How a Payment was made. The values match the payments.method column. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Numerário',
            self::Card => 'Cartão',
            self::BankTransfer => 'Transferência',
            self::Other => 'Outro',
        };
    }
}
