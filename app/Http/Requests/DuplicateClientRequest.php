<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DuplicateClientRequest extends FormRequest
{
    /**
     * The value the staff member typed in one field, and the Client to leave out of the search.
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
