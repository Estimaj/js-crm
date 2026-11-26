<?php

namespace App\Models;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use Database\Factories\ObligationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A reminder of something owed to the authorities by a due date. The amount is
 * optional, in thousandths (ADR 0002), and never counts in any figure.
 * Obligations are hard-deleted.
 *
 * @property ObligationType $type
 * @property ObligationStatus $status
 * @property Carbon $due_date
 * @property int|null $amount
 */
class Obligation extends Model
{
    /** @use HasFactory<ObligationFactory> */
    use HasFactory;

    protected $fillable = ['type', 'description', 'due_date', 'amount', 'status'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'type' => ObligationType::class,
            'due_date' => 'date',
            'amount' => 'integer',
            'status' => ObligationStatus::class,
        ];
    }
}
