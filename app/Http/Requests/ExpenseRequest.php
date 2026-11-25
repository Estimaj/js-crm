<?php

namespace App\Http\Requests;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Rules\MoneyFormat;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Records an Expense: amount in euros above zero, a 23% or 0% VAT rate, a kind and a status. */
class ExpenseRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'string', new MoneyFormat(allowZero: false)],
            'date' => ['required', 'date_format:Y-m-d'],
            'vat_rate' => ['required', 'integer', Rule::in([23, 0])],
            'kind' => ['required', 'string', Rule::enum(ExpenseKind::class)],
            'status' => ['required', 'string', Rule::enum(ExpenseStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['description' => 'descrição', 'amount' => 'valor', 'date' => 'data', 'vat_rate' => 'IVA', 'kind' => 'tipo', 'status' => 'estado'];
    }

    /**
     * The validated input with the amount in thousandths.
     *
     * @return array{description: string, amount: int, date: string, vat_rate: int, kind: string, status: string}
     */
    public function expenseAttributes(): array
    {
        $data = $this->validated();

        return [
            'description' => trim($data['description']),
            'amount' => (int) Format::parseThousandths($data['amount']),
            'date' => $data['date'],
            'vat_rate' => (int) $data['vat_rate'],
            'kind' => $data['kind'],
            'status' => $data['status'],
        ];
    }
}
