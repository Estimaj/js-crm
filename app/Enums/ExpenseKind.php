<?php

namespace App\Enums;

/** An Expense's kind. The values match the expenses.kind column. */
enum ExpenseKind: string
{
    case Fixed = 'fixed';
    case Variable = 'variable';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixa',
            self::Variable => 'Variável',
            self::Other => 'Outra',
        };
    }
}
