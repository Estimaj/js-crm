<?php

namespace App\Enums;

/** A part of the day, with the greeting shown in it. */
enum TimeOfDay
{
    /** 05:00 to 11:59. */
    case Morning;

    /** 12:00 to 19:59. */
    case Afternoon;

    /** 20:00 to 04:59. */
    case Night;

    public static function fromHour(int $hour): self
    {
        return match (true) {
            $hour >= 20 || $hour < 5 => self::Night,
            $hour >= 12 => self::Afternoon,
            default => self::Morning,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Morning => 'Bom dia',
            self::Afternoon => 'Boa tarde',
            self::Night => 'Boa noite',
        };
    }
}
