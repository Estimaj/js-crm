<?php

namespace App\Enums;

/** The Appointments grid views. */
enum AppointmentView: string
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
