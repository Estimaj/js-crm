<?php

namespace App\Services\Business;

use App\Enums\ExpenseStatus;
use App\Models\Expense;

/**
 * Records the salon's Expenses. One created as paid is stamped with when it
 * was paid; a pending one has no paid-at.
 */
final class ExpensesService
{
    /**
     * @param  array{description: string, amount: int, date: string, vat_rate: int, kind: string, status: string}  $attributes  Amount in thousandths.
     */
    public function create(array $attributes): Expense
    {
        $paid = $attributes['status'] === ExpenseStatus::Paid->value;

        return Expense::query()->create($attributes + ['paid_at' => $paid ? now() : null]);
    }

    /**
     * Changing the status to paid stamps paid-at; changing it back to pending clears it.
     * An Expense that stays paid keeps its paid-at.
     *
     * @param  array{description: string, amount: int, date: string, vat_rate: int, kind: string, status: string}  $attributes  Amount in thousandths.
     */
    public function update(Expense $expense, array $attributes): Expense
    {
        $paidAt = $attributes['status'] === ExpenseStatus::Paid->value ? ($expense->paid_at ?? now()) : null;

        $expense->update($attributes + ['paid_at' => $paidAt]);

        return $expense;
    }

    /** Sets the status to paid and paid-at to now (kept if already paid). The date doesn't change. */
    public function markPaid(Expense $expense): Expense
    {
        $expense->update(['status' => ExpenseStatus::Paid, 'paid_at' => $expense->paid_at ?? now()]);

        return $expense;
    }

    public function delete(Expense $expense): void
    {
        $expense->delete();
    }
}
