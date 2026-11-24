<?php

namespace App\Enums;

/** The Agenda grid views. */
enum AgendaView: string
{
    case Day = 'day';
    case Week = 'week';

    public function label(): string
    {
        return match ($this) {
            self::Day => 'Dia',
            self::Week => 'Semana',
        };
    }
}
