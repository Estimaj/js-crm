<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Marks an Obligation done, optionally carrying the accepted offer of a paid Despesa associada. */
class ObligationDoneRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ObligationRequest::linkedExpenseRules();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ObligationRequest::linkedExpenseAttributeNames();
    }

    /**
     * The offered Despesa associada with its amount in thousandths, or null when skipped.
     *
     * @return array{description: string, amount: int, vat_rate: int, kind: string}|null
     */
    public function linkedExpenseAttributes(): ?array
    {
        return ObligationRequest::linkedExpenseFrom($this->validated('expense'));
    }
}
