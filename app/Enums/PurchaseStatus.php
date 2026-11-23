<?php

namespace App\Enums;

/** A Purchase's status. The values match the purchases.status column. */
enum PurchaseStatus: string
{
    case UnderReview = 'under_review';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::UnderReview => 'Em revisão',
            self::Confirmed => 'Confirmada',
        };
    }
}
