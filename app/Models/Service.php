<?php

namespace App\Models;

use App\Concerns\HasSelectable;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A treatment the salon offers. The price is in thousandths of a euro
 * (ADR 0002). Archiving is a soft delete. Its cost and margin are calculated,
 * never stored.
 */
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    use HasSelectable;
    use SoftDeletes;

    protected $fillable = ['name', 'description', 'duration_minutes', 'price', 'uses_colour_formula', 'service_category_id'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price' => 'integer',
            'uses_colour_formula' => 'boolean',
        ];
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id')->withTrashed();
    }

    /** @return HasMany<ServiceProduct, $this> */
    public function serviceProducts(): HasMany
    {
        return $this->hasMany(ServiceProduct::class);
    }

    /**
     * Service cost in thousandths of a euro: each Product's quantity at its
     * cost per unit, plus the duration at the Hourly rate. Needs
     * `serviceProducts.product` loaded (archived Products included).
     */
    public function cost(int $hourlyRate): int
    {
        $products = $this->serviceProducts->sum(
            fn (ServiceProduct $line): int => self::productsCost($line->quantity, $line->product->cost_per_unit),
        );

        return $products + self::labourCost($this->duration_minutes, $hourlyRate);
    }

    public function estimatedMargin(int $hourlyRate): int
    {
        return $this->price - $this->cost($hourlyRate);
    }

    /**
     * A quantity (thousandths of a base unit) at a cost per unit (thousandths
     * of a euro), rounded half up. The editor repeats this arithmetic.
     */
    public static function productsCost(int $quantity, int $costPerUnit): int
    {
        return intdiv($quantity * $costPerUnit + 500, 1000);
    }

    /**
     * The duration at the Hourly rate, rounded half up.
     */
    public static function labourCost(int $minutes, int $hourlyRate): int
    {
        return intdiv($minutes * $hourlyRate + 30, 60);
    }
}
