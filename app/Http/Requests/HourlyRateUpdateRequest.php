<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class HourlyRateUpdateRequest extends FormRequest
{
    /**
     * Euros as typed: whole or with up to three decimals, comma or dot.
     * Never negative, and small enough to store in thousandths.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'hourly_rate' => ['required', 'string', 'regex:/^\d{1,7}([.,]\d{1,3})?$/'],
        ];
    }

    /**
     * The Hourly rate in thousandths of a euro (ADR 0002).
     */
    public function hourlyRateThousandths(): int
    {
        $typed = str_replace(',', '.', trim($this->string('hourly_rate')->toString()));
        [$whole, $fraction] = array_pad(explode('.', $typed), 2, '');

        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }
}
