<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SupplierRequest extends FormRequest
{
    /**
     * Only the name is required.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'nif' => ['nullable', 'string', 'regex:/^\d{9}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['nif.regex' => 'O NIF deve ter 9 dígitos.'];
    }

    /**
     * Trimmed fields, with blank optional ones stored as null.
     *
     * @return array<string, string|null>
     */
    public function supplierAttributes(): array
    {
        return collect($this->validated())
            ->map(fn ($value) => is_string($value) && trim($value) !== '' ? trim($value) : null)
            ->all();
    }
}
