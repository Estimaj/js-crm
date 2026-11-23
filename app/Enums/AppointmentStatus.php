<?php

namespace App\Enums;

/** An Appointment's status. The values match the appointments.status column. */
enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Confirmed => 'Confirmada',
            self::Completed => 'Realizada',
            self::Cancelled => 'Cancelada',
            self::NoShow => 'Faltou',
        };
    }
}
