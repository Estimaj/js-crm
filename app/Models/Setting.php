<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Salon-wide configuration. The app keeps exactly one row.
 */
class Setting extends Model
{
    protected $fillable = ['hourly_rate'];

    protected function casts(): array
    {
        return ['hourly_rate' => 'integer'];
    }

    /**
     * The single settings row, created on first use if it is missing.
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['hourly_rate' => 0]);
    }
}
