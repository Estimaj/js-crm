<?php

namespace App\Http\Requests;

use App\Models\ServiceCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceCategoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * The name is required and unique among active categories. Renaming
     * ignores the category itself.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('service_categories', 'name')
                    ->whereNull('deleted_at')
                    ->ignore($category instanceof ServiceCategory ? $category->id : null),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Indique o nome da categoria.',
            'name.max' => 'O nome da categoria é demasiado longo.',
            'name.unique' => 'Já existe uma categoria com este nome.',
        ];
    }

    public function categoryName(): string
    {
        return $this->validated('name');
    }
}
