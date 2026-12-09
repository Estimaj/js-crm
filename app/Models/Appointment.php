<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use Carbon\Carbon;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One Service for one Client with one Staff member at a set time. Price,
 * duration and Hourly rate are copied when it is created (ADR 0002: thousandths),
 * so later changes to the Service or the Hourly rate do not alter it. The
 * Service category is copied the same way, and follows the Service only when
 * the Appointment's Service is changed. The one exception is the edit form:
 * picking a Service there takes its current price and duration, and saving
 * stores the values the form shows.
 *
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'client_id', 'user_id', 'service_id', 'service_category_id', 'starts_at', 'ends_at', 'status',
        'price', 'duration_minutes', 'hourly_rate', 'colour_formula', 'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'price' => 'integer',
            'duration_minutes' => 'integer',
            'hourly_rate' => 'integer',
        ];
    }

    /**
     * Completed Appointments: the Visits.
     *
     * @param  Builder<Appointment>  $query
     */
    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', AppointmentStatus::Completed->value);
    }

    /**
     * @param  Builder<Appointment>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', AppointmentStatus::Pending->value);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    /**
     * The Service category the Appointment was booked with, archived ones included.
     *
     * @return BelongsTo<ServiceCategory, $this>
     */
    public function serviceCategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** The price minus the Payments made towards it. */
    public function outstandingBalance(): int
    {
        $paid = $this->relationLoaded('payments') ? $this->payments->sum('amount') : $this->payments()->sum('amount');

        return $this->price - (int) $paid;
    }
}
