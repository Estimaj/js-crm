<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Deletes an Obligation, optionally carrying the user's answer to delete its Despesa associada too. */
class ObligationDeleteRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['delete_expense' => ['nullable', 'boolean']];
    }

    /** True only when the user chose to delete the linked Expense; keep is the default. */
    public function deleteExpense(): bool
    {
        return $this->boolean('delete_expense');
    }
}
