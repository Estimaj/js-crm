<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Product of a Purchase. units_received, total_paid and unit_cost are in
 * thousandths (ADR 0002); unit_cost is set when the Purchase is confirmed.
 */
class PurchaseLine extends Model
{
    protected $fillable = ['product_id', 'units_received', 'total_paid', 'unit_cost'];

    protected function casts(): array
    {
        return [
            'units_received' => 'integer',
            'total_paid' => 'integer',
            'unit_cost' => 'integer',
        ];
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class)->withTrashed();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
