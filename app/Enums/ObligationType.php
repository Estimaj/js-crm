<?php

namespace App\Enums;

/** An Obligation's type. The values match the obligations.type column. */
enum ObligationType: string
{
    case Iva = 'iva';
    case SocialSecurity = 'social_security';
    case Irs = 'irs';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Iva => 'IVA',
            self::SocialSecurity => 'Segurança Social',
            self::Irs => 'IRS',
            self::Other => 'Outra',
        };
    }
}
