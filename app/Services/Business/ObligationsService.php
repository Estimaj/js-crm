<?php

namespace App\Services\Business;

use App\Enums\ExpenseStatus;
use App\Enums\ObligationStatus;
use App\Enums\ObligationTone;
use App\Models\Obligation;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the salon's Obligation reminders and works out how urgent each one is.
 * Obligations never count in the Balance figures.
 */
final class ObligationsService
{
    public function __construct(private readonly ExpensesService $expenses) {}

    /**
     * @param  array{type: string, description: string, due_date: string, amount: int|null, status: string}  $attributes  Amount in thousandths, or null while to be confirmed.
     * @param  array{description: string, amount: int, vat_rate: int, kind: string}|null  $linkedExpense  The accepted offer of a Despesa associada, or null when declined.
     */
    public function create(array $attributes, ?array $linkedExpense = null): Obligation
    {
        return DB::transaction(function () use ($attributes, $linkedExpense) {
            $obligation = Obligation::query()->create($attributes);
            $this->linkExpense($obligation, $linkedExpense);

            return $obligation;
        });
    }

    /**
     * @param  array{type: string, description: string, due_date: string, amount: int|null, status: string}  $attributes  Amount in thousandths, or null while to be confirmed.
     * @param  array{description: string, amount: int, vat_rate: int, kind: string}|null  $linkedExpense  The accepted offer of a Despesa associada, or null when declined.
     * @param  bool  $deleteExpense  The user's answer to delete the Linked expense too; only honoured when the amount is cleared.
     */
    public function update(Obligation $obligation, array $attributes, ?array $linkedExpense = null, bool $deleteExpense = false): Obligation
    {
        return DB::transaction(function () use ($obligation, $attributes, $linkedExpense, $deleteExpense) {
            $expense = $obligation->expense;
            $clearing = $attributes['amount'] === null && $obligation->amount !== null;
            $obligation->update($attributes);

            if ($clearing && $deleteExpense && $expense !== null) {
                $obligation->update(['expense_id' => null]);
                $this->expenses->delete($expense);
            } else {
                $this->mirrorExpense($obligation);
            }

            $this->linkExpense($obligation, $linkedExpense);

            return $obligation;
        });
    }

    /**
     * Carries the Obligation's description, amount, due date and status over to its linked Expense, whatever
     * that Expense's status (to do is pending, done is paid; paid-at follows the Expense rules). An empty
     * amount leaves the Expense's last amount. VAT and kind are never copied after creation.
     */
    private function mirrorExpense(Obligation $obligation): void
    {
        $expense = $obligation->expense;

        if ($expense === null) {
            return;
        }

        $this->expenses->update($expense, [
            'description' => $obligation->description,
            'amount' => $obligation->amount ?? $expense->amount,
            'date' => $obligation->due_date->toDateString(),
            'vat_rate' => $expense->vat_rate,
            'kind' => $expense->kind->value,
            'status' => $this->expenseStatus($obligation),
        ]);
    }

    /** To do is pending, done is paid. */
    private function expenseStatus(Obligation $obligation): string
    {
        return $obligation->status === ObligationStatus::Done ? ExpenseStatus::Paid->value : ExpenseStatus::Pending->value;
    }

    /**
     * Creates the accepted Despesa associada, dated on the due date and paid when the Obligation is done.
     * Ignored when the Obligation has no amount or already has a linked Expense (at most one).
     *
     * @param  array{description: string, amount: int, vat_rate: int, kind: string}|null  $linkedExpense
     */
    private function linkExpense(Obligation $obligation, ?array $linkedExpense): void
    {
        if ($linkedExpense === null || $obligation->amount === null || $obligation->expense_id !== null) {
            return;
        }

        $expense = $this->expenses->create($linkedExpense + [
            'date' => $obligation->due_date->toDateString(),
            'status' => $this->expenseStatus($obligation),
        ]);

        $obligation->update(['expense_id' => $expense->id]);
    }

    /**
     * Marks the Obligation done and its linked Expense paid, the same way a save with status done does.
     * With no linked Expense, an accepted offer creates a paid one; skipping creates none.
     *
     * @param  array{description: string, amount: int, vat_rate: int, kind: string}|null  $linkedExpense  The accepted offer of a paid Despesa associada, or null when skipped.
     */
    public function markDone(Obligation $obligation, ?array $linkedExpense = null): Obligation
    {
        return DB::transaction(function () use ($obligation, $linkedExpense) {
            $obligation->update(['status' => ObligationStatus::Done]);
            $this->mirrorExpense($obligation);
            $this->linkExpense($obligation, $linkedExpense);

            return $obligation;
        });
    }

    /** Deletes the Obligation. Its Linked expense stays in Despesas, unlinked, unless the user answered to delete it too. */
    public function delete(Obligation $obligation, bool $deleteExpense = false): void
    {
        DB::transaction(function () use ($obligation, $deleteExpense) {
            $expense = $obligation->expense;
            $obligation->delete();

            if ($deleteExpense && $expense !== null) {
                $this->expenses->delete($expense);
            }
        });
    }

    /**
     * The to-do Obligations by due date, then the done ones by due date.
     *
     * @return list<Obligation>
     */
    public function ordered(): array
    {
        return Obligation::query()
            ->with('expense')
            ->orderByRaw("case status when 'todo' then 0 else 1 end")
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * The count, the next due date and the amount of the to-do Obligations. An empty amount adds nothing.
     *
     * @return array{todo_count: int, next_due: ?string, todo_amount: int}
     */
    public function summary(): array
    {
        $todo = Obligation::query()->where('status', ObligationStatus::Todo->value);

        return [
            'todo_count' => $todo->count(),
            'next_due' => $todo->min('due_date'),
            'todo_amount' => (int) $todo->sum('amount'),
        ];
    }

    /**
     * Danger when to do and past due, warning when to do and due within one calendar month
     * from today (Europe/Lisbon, today included), neutral otherwise.
     */
    public function tone(Obligation $obligation): ObligationTone
    {
        if ($obligation->status !== ObligationStatus::Todo) {
            return ObligationTone::Neutral;
        }

        $due = $obligation->due_date->toDateString();
        $today = now();

        return match (true) {
            $due < $today->toDateString() => ObligationTone::Danger,
            $due <= $today->addMonthNoOverflow()->toDateString() => ObligationTone::Warning,
            default => ObligationTone::Neutral,
        };
    }
}
