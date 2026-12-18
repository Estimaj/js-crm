<?php

namespace App\Http\Requests;

use App\Models\ServiceCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Eliminating a category is refused while any active (not archived) Service holds it. The refusal names the
 * category and the count, and goes back to the Categorias page on the `category` key, which shows it on that row.
 */
class ServiceCategoryDeleteRequest extends FormRequest
{
    protected $redirectRoute = 'service-categories.index';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $category = $this->route('category');

                if (! $category instanceof ServiceCategory) {
                    return;
                }

                $active = $category->services()->count();

                if ($active > 0) {
                    $validator->errors()->add('category', sprintf(
                        'Não é possível eliminar "%s": tem %d %s.',
                        $category->name,
                        $active,
                        $active === 1 ? 'serviço ativo' : 'serviços ativos',
                    ));
                }
            },
        ];
    }
}
