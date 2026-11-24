<?php

namespace App\Http\Requests;

use App\Enums\QuantityUnit;
use App\Rules\MoneyFormat;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * Quantities and euros are typed whole or with up to three decimals.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $money = ['string', new MoneyFormat(9)];

        return [
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', Rule::enum(QuantityUnit::class)],
            // Package content must be above zero: it divides the package cost.
            'content_quantity' => ['required', 'string', 'regex:/^(?!0+([.,]0+)?$)\d{1,9}([.,]\d{1,3})?$/'],
            'total_cost' => ['required', ...$money],
            // A quantity, not money: whole or with up to three decimals.
            'minimum_quantity' => ['nullable', 'string', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
        ];
    }

    /**
     * The validated Product fields, with quantities and money in thousandths
     * (ADR 0002).
     *
     * @return array<string, int|string>
     */
    public function productAttributes(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'unit' => $this->string('unit')->toString(),
            'content_quantity' => Format::parseThousandths($this->string('content_quantity')->toString()),
            'total_cost' => Format::parseThousandths($this->string('total_cost')->toString()),
            'minimum_quantity' => Format::parseThousandths($this->string('minimum_quantity')->toString()) ?? 0,
        ];
    }
}
