<?php

namespace App\Http\Requests;

use App\Models\ServiceCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The target of a Replace must be an active category other than the source.
 */
class ServiceCategoryReplaceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $source = $this->route('category');

        return [
            'target_id' => [
                'required',
                'integer',
                Rule::notIn([$source instanceof ServiceCategory ? $source->id : null]),
                Rule::exists('service_categories', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_id.required' => 'Escolha a categoria de destino.',
            'target_id.not_in' => 'Escolha uma categoria diferente.',
            'target_id.exists' => 'Essa categoria já não está ativa. Escolha outra.',
        ];
    }

    public function target(): ServiceCategory
    {
        return ServiceCategory::query()->findOrFail($this->integer('target_id'));
    }
}
