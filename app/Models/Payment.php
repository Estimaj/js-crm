<?php

namespace App\Models;

use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An amount a Client paid towards an Appointment, in thousandths (ADR 0004).
 * Removing one is a soft delete.
 *
 * @property Carbon $received_on
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    use SoftDeletes;

    public const METHODS = ['cash', 'card', 'bank_transfer', 'other'];

    protected $fillable = ['appointment_id', 'amount', 'method', 'received_on', 'recorded_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'received_on' => 'date'];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
