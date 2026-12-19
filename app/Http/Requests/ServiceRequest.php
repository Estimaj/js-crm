<?php

namespace App\Http\Requests;

use App\Concerns\TrimsToNull;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Rules\MoneyFormat;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ServiceRequest extends FormRequest
{
    use TrimsToNull;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Active categories only: a Service whose category was archived picks another one to save.
            'service_category_id' => ['required', 'integer', ServiceCategory::selectableExists()],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'price' => ['required', 'string', new MoneyFormat],
            'uses_colour_formula' => ['required', 'boolean'],
            'products' => ['present', 'array'],
            // A Service already using an archived Product may keep it.
            'products.*.product_id' => ['required', 'integer', 'distinct', Product::selectableExists($this->service()?->serviceProducts()->pluck('product_id')->all())],
            'products.*.quantity' => ['required', 'string', 'regex:/^(?!0+([.,]0+)?$)\d{1,6}([.,]\d{1,3})?$/'],
        ];
    }

    private function service(): ?Service
    {
        $service = $this->route('service');

        return $service instanceof Service ? $service : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'service_category_id' => 'categoria',
            'name' => 'nome',
            'description' => 'descrição',
            'duration_minutes' => 'duração',
            'price' => 'preço',
            'uses_colour_formula' => 'fórmula de cor',
            'products' => 'produtos',
            'products.*.product_id' => 'produto',
            'products.*.quantity' => 'quantidade',
        ];
    }

    /**
     * The description is trimmed, and a blank one is stored as null.
     *
     * @return array<string, int|string|bool|null>
     */
    public function serviceAttributes(): array
    {
        return [
            'service_category_id' => $this->integer('service_category_id'),
            'name' => $this->string('name')->trim()->toString(),
            'description' => $this->nullableText('description'),
            'duration_minutes' => $this->integer('duration_minutes'),
            'price' => (int) Format::parseThousandths($this->string('price')->toString()),
            'uses_colour_formula' => $this->boolean('uses_colour_formula'),
        ];
    }

    /**
     * @return list<array{product_id: int, quantity: int}>
     */
    public function productAttributes(): array
    {
        /** @var array<int, array<string, string>> $lines */
        $lines = $this->validated('products');

        return array_map(fn (array $line): array => [
            'product_id' => (int) $line['product_id'],
            'quantity' => (int) Format::parseThousandths($line['quantity']),
        ], array_values($lines));
    }
}
