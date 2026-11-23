<?php

namespace App\Http\Requests;

use App\Models\Service;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'price' => ['required', 'string', 'regex:/^\d{1,7}([.,]\d{1,3})?$/'],
            'uses_colour_formula' => ['required', 'boolean'],
            'products' => ['present', 'array'],
            // A Service already using an archived Product may keep it.
            'products.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')
                    ->orWhereIn('id', $this->service()?->serviceProducts()->pluck('product_id')->all() ?? []),
            )],
            'products.*.quantity' => ['required', 'string', 'regex:/^(?!0+([.,]0+)?$)\d{1,6}([.,]\d{1,3})?$/'],
        ];
    }

    private function service(): ?Service
    {
        $service = $this->route('servico');

        return $service instanceof Service ? $service : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'duration_minutes' => 'duração',
            'price' => 'preço',
            'uses_colour_formula' => 'fórmula de cor',
            'products' => 'produtos',
            'products.*.product_id' => 'produto',
            'products.*.quantity' => 'quantidade',
        ];
    }

    /**
     * @return array<string, int|string|bool>
     */
    public function serviceAttributes(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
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
