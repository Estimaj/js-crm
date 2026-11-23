<?php

namespace App\Http\Requests;

use App\Enums\StockAdjustmentDirection;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::enum(StockAdjustmentDirection::class)],
            // Above zero: the direction carries the sign.
            'quantity' => ['required', 'string', 'regex:/^(?!0+([.,]0+)?$)\d{1,9}([.,]\d{1,3})?$/'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'direction' => 'tipo de ajuste',
            'quantity' => 'quantidade',
            'reason' => 'motivo',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['reason' => trim($this->string('reason')->toString())]);
    }

    /**
     * The signed quantity in thousandths.
     */
    public function signedQuantity(): int
    {
        $quantity = (int) Format::parseThousandths($this->string('quantity')->toString());

        return $this->string('direction')->toString() === StockAdjustmentDirection::Decrease->value ? -$quantity : $quantity;
    }
}
