<?php

namespace App\Http\Requests;

use App\Models\ServiceCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Restoring checks the archived category's own name against the active ones,
 * with the same rule and message as creating or renaming.
 */
class ServiceCategoryRestoreRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $category = $this->route('category');

        $this->merge(['name' => $category instanceof ServiceCategory ? $category->name : null]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                Rule::unique('service_categories', 'name')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Já existe uma categoria com este nome.',
        ];
    }
}
