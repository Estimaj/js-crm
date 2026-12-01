<?php

namespace App\Models;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use Database\Factories\ObligationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property int|null $expense_id
 */
class Obligation extends Model
{
    /** @use HasFactory<ObligationFactory> */
    use HasFactory;

    protected $fillable = ['type', 'description', 'due_date', 'amount', 'status', 'expense_id'];

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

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
