<?php

namespace App\Enums;

/** An Obligation's status. The values match the obligations.status column. */
enum ObligationStatus: string
{
    case Todo = 'todo';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'Por tratar',
            self::Done => 'Tratada',
        };
    }
}
