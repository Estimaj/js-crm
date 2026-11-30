<?php

namespace App\Http\Requests;

use App\Enums\ExpenseKind;
use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use App\Rules\MoneyFormat;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adds or edits an Obligation: a type, a description, a due date, an optional amount in euros and a status. */
class ObligationRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(ObligationType::class)],
            'description' => ['required', 'string', 'max:255'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'string', new MoneyFormat(allowZero: false)],
            'status' => ['required', 'string', Rule::enum(ObligationStatus::class)],
            'delete_expense' => ['nullable', 'boolean'],
            ...self::linkedExpenseRules(),
        ];
    }

    /** The user's answer to delete the Linked expense too when the amount is cleared; keep is the default. */
    public function deleteExpense(): bool
    {
        return $this->boolean('delete_expense');
    }

    /**
     * The rules for the answer to "Criar despesa associada?": present means yes, with the offered values.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function linkedExpenseRules(): array
    {
        return [
            'expense' => ['nullable', 'array'],
            'expense.description' => ['required_with:expense', 'string', 'max:255'],
            'expense.amount' => ['required_with:expense', 'string', new MoneyFormat(allowZero: false)],
            'expense.vat_rate' => ['required_with:expense', 'integer', Rule::in([23, 0])],
            'expense.kind' => ['required_with:expense', 'string', Rule::enum(ExpenseKind::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function linkedExpenseAttributeNames(): array
    {
        return [
            'expense.description' => 'descrição da despesa associada', 'expense.amount' => 'valor da despesa associada',
            'expense.vat_rate' => 'IVA da despesa associada', 'expense.kind' => 'tipo da despesa associada',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => 'tipo', 'description' => 'descrição', 'due_date' => 'prazo', 'amount' => 'valor', 'status' => 'estado',
            ...self::linkedExpenseAttributeNames(),
        ];
    }

    /**
     * The validated input with the amount in thousandths, or null when left empty.
     *
     * @return array{type: string, description: string, due_date: string, amount: int|null, status: string}
     */
    public function obligationAttributes(): array
    {
        $data = $this->validated();

        return [
            'type' => $data['type'],
            'description' => trim($data['description']),
            'due_date' => $data['due_date'],
            'amount' => isset($data['amount']) ? Format::parseThousandths($data['amount']) : null,
            'status' => $data['status'],
        ];
    }

    /**
     * The Despesa associada the user accepted to create, with its amount in thousandths, or null when declined.
     *
     * @return array{description: string, amount: int, vat_rate: int, kind: string}|null
     */
    public function linkedExpenseAttributes(): ?array
    {
        return self::linkedExpenseFrom($this->validated('expense'));
    }

    /**
     * @param  array{description: string, amount: string, vat_rate: int|string, kind: string}|null  $data  The validated `expense` answer.
     * @return array{description: string, amount: int, vat_rate: int, kind: string}|null
     */
    public static function linkedExpenseFrom(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        return [
            'description' => trim($data['description']),
            'amount' => (int) Format::parseThousandths($data['amount']),
            'vat_rate' => (int) $data['vat_rate'],
            'kind' => $data['kind'],
        ];
    }
}
