<?php

namespace App\Enums;

/** How the Clients list is ordered. */
enum ClientSort: string
{
    case Name = 'name';
    case Visit = 'visit';

    public function label(): string
    {
        return match ($this) {
            self::Name => 'Nome',
            self::Visit => 'Última visita',
        };
    }
}
