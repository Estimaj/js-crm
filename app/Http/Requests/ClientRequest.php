<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ClientRequest extends FormRequest
{
    /**
     * Only the name is required. Nothing is unique: two Clients may share a name.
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
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nif.regex' => 'O NIF deve ter 9 dígitos.',
            'birth_date.before_or_equal' => 'A data de nascimento não pode ser no futuro.',
        ];
    }

    /**
     * Trimmed fields, with blank optional ones stored as null.
     *
     * @return array<string, string|null>
     */
    public function clientAttributes(): array
    {
        return collect($this->validated())
            ->map(fn ($value) => is_string($value) && trim($value) !== '' ? trim($value) : null)
            ->all();
    }
}
