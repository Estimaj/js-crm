<?php

namespace App\Services\Stock;

use App\Models\Purchase;

/**
 * What a Purchase cost: the sum of what its lines paid, in thousandths.
 */
final class PurchaseTotalsService
{
    /**
     * From the lines already loaded on the Purchase.
     */
    public static function of(Purchase $purchase): int
    {
        return (int) $purchase->lines->sum('total_paid');
    }

    /**
     * From the `total` the list query summed in the database.
     */
    public static function listed(Purchase $purchase): int
    {
        return (int) $purchase->getAttribute('total');
    }
}
