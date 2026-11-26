<?php

namespace App\Services\Business;

use App\Enums\ObligationStatus;
use App\Enums\ObligationTone;
use App\Models\Obligation;

/**
 * Keeps the salon's Obligation reminders and works out how urgent each one is.
 * Obligations never count in the Balance figures.
 */
final class ObligationsService
{
    /**
     * @param  array{type: string, description: string, due_date: string, amount: int|null, status: string}  $attributes  Amount in thousandths, or null while to be confirmed.
     */
    public function create(array $attributes): Obligation
    {
        return Obligation::query()->create($attributes);
    }

    /**
     * @param  array{type: string, description: string, due_date: string, amount: int|null, status: string}  $attributes  Amount in thousandths, or null while to be confirmed.
     */
    public function update(Obligation $obligation, array $attributes): Obligation
    {
        $obligation->update($attributes);

        return $obligation;
    }

    public function markDone(Obligation $obligation): Obligation
    {
        $obligation->update(['status' => ObligationStatus::Done]);

        return $obligation;
    }

    public function delete(Obligation $obligation): void
    {
        $obligation->delete();
    }

    /**
     * The to-do Obligations by due date, then the done ones by due date.
     *
     * @return list<Obligation>
     */
    public function ordered(): array
    {
        return Obligation::query()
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
