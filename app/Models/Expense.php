<?php

namespace App\Models;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A cost the salon records by hand that is not a Purchase, in thousandths
 * (ADR 0002). A paid Expense counts on its own date and keeps when it was
 * marked paid. Expenses are hard-deleted.
 *
 * @property Carbon $date
 * @property ExpenseKind $kind
 * @property ExpenseStatus $status
 * @property Carbon|null $paid_at
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    protected $fillable = ['description', 'amount', 'date', 'vat_rate', 'kind', 'status', 'paid_at'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'date' => 'date',
            'vat_rate' => 'integer',
            'kind' => ExpenseKind::class,
            'status' => ExpenseStatus::class,
            'paid_at' => 'datetime',
        ];
    }
}
