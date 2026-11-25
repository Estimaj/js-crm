<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A delivery from one Supplier. It is under review until confirmed; only
 * confirming creates stock. Deleting is a soft delete.
 *
 * @property Carbon $purchase_date
 * @property Carbon|null $confirmed_at
 * @property int $vat_rate 23 or 0
 * @property-read numeric-string|int|null $total Sum of the lines, from withSum('lines as total', 'total_paid')
 */
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['supplier_id', 'purchase_date', 'vat_rate'];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'confirmed_at' => 'datetime',
            'vat_rate' => 'integer',
        ];
    }

    /**
     * Confirmed Purchases that are not deleted: the ones that count for stock and spend.
     *
     * @param  Builder<Purchase>  $query
     */
    public function scopeConfirmed(Builder $query): void
    {
        $query->where('status', PurchaseStatus::Confirmed->value)->whereNull('deleted_at');
    }

    public function isConfirmed(): bool
    {
        return $this->status === PurchaseStatus::Confirmed->value;
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return HasMany<PurchaseLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('id');
    }
}
