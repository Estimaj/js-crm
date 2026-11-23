<?php

namespace App\Models;

use Database\Factories\TimeBlockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A period when a Staff member is unavailable. Internal to the salon, never an
 * Appointment. Removing one is a hard delete.
 *
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 */
class TimeBlock extends Model
{
    /** @use HasFactory<TimeBlockFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'starts_at', 'ends_at', 'reason'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A whole-day block runs from midnight to midnight. */
    public function isWholeDay(): bool
    {
        return $this->starts_at->isStartOfDay() && $this->ends_at->isStartOfDay();
    }
}
