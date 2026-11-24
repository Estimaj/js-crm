<?php

namespace App\Models;

use App\Models\Concerns\HasSelectable;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business the salon buys Products from. Archiving is a soft delete, so
 * old Purchases keep pointing at it.
 */
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    use HasSelectable;
    use SoftDeletes;

    protected $fillable = ['name', 'phone', 'email', 'nif'];

    /** @return HasMany<Purchase, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
