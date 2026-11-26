<?php

namespace App\Enums;

/** An Expense's status. The values match the expenses.status column. */
enum ExpenseStatus: string
{
    case Paid = 'paid';
    case Pending = 'pending';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Paga',
            self::Pending => 'Pendente',
        };
    }
}
