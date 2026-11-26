<?php

namespace App\Services\Business;

use App\Enums\ExpenseStatus;
use App\Models\Expense;

/**
 * Records the salon's Expenses. One created as paid is stamped with when it
 * was paid; a pending one has no paid-at.
 */
final class Expenses
{
    /**
     * @param  array{description: string, amount: int, date: string, vat_rate: int, kind: string, status: string}  $attributes  Amount in thousandths.
     */
    public function create(array $attributes): Expense
    {
        $paid = $attributes['status'] === ExpenseStatus::Paid->value;

        return Expense::query()->create($attributes + ['paid_at' => $paid ? now() : null]);
    }
}
