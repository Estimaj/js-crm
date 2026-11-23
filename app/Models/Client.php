<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person the salon serves. Archiving is a soft delete, so the Client's
 * history stays.
 *
 * @property Carbon|null $birth_date
 * @property-read string|null $last_visit Latest Completed Appointment start, selected by the Clientes list
 * @property-read int|string|null $visit_count Completed Appointments, selected by the Clientes list
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['name', 'phone', 'email', 'nif', 'birth_date', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<ClientFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ClientFile::class);
    }
}
