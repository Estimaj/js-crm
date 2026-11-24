<?php

namespace App\Models;

use App\Models\Concerns\HasSelectable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something the salon buys and uses. Quantities and money are in thousandths
 * (ADR 0002). Archiving is a soft delete, so history stays intact.
 *
 * @property-read int $cost_per_unit
 * @property-read int|null $stock
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use HasSelectable;
    use SoftDeletes;

    protected $fillable = ['name', 'unit', 'content_quantity', 'total_cost', 'minimum_quantity'];

    protected function casts(): array
    {
        return [
            'content_quantity' => 'integer',
            'total_cost' => 'integer',
            'minimum_quantity' => 'integer',
        ];
    }

    /** @return HasMany<StockMovement, $this> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Package cost divided by package content, in thousandths of a euro per
     * base unit, rounded half up.
     *
     * @return Attribute<int, never>
     */
    protected function costPerUnit(): Attribute
    {
        return Attribute::get(fn (): int => intdiv(
            $this->total_cost * 1000 + intdiv($this->content_quantity, 2),
            $this->content_quantity,
        ));
    }

    /**
     * Adds a `stock` attribute: the sum of the Product's Stock movements.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeWithStock(Builder $query): void
    {
        $query->withSum('stockMovements as stock', 'quantity');
    }

    /**
     * Needs the `stock` attribute from the withStock scope.
     */
    public function isLowStock(): bool
    {
        return (int) $this->stock < $this->minimum_quantity;
    }
}
