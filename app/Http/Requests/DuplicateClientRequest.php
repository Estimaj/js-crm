<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DuplicateClientRequest extends FormRequest
{
    /**
     * The name or phone the staff member typed, for the duplicate check, and the id of a Client to leave out of it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'exclude_client_id' => ['nullable', 'integer'],
        ];
    }
}
