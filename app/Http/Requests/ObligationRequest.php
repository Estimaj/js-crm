<?php

namespace App\Http\Requests;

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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => 'tipo', 'description' => 'descrição', 'due_date' => 'prazo', 'amount' => 'valor', 'status' => 'estado'];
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
}
