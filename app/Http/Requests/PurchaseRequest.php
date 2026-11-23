<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Purchase;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $this->purchase()?->supplier_id),
            )],
            'purchase_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')
                    ->orWhereIn('id', $this->purchase()?->lines()->pluck('product_id')->all() ?? []),
            )],
            'lines.*.packages' => ['required', 'string', 'regex:/^(?!0+$)\d{1,6}$/'],
            'lines.*.total_paid' => ['required', 'string', 'regex:/^(?!0+([.,]0+)?$)\d{1,9}([.,]\d{1,3})?$/'],
        ];
    }

    /**
     * The Purchase being edited, whose archived Supplier and Products stay valid.
     */
    private function purchase(): ?Purchase
    {
        $purchase = $this->route('compra');

        return $purchase instanceof Purchase ? $purchase : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'fornecedor',
            'purchase_date' => 'data',
            'lines' => 'linhas',
            'lines.*.product_id' => 'produto',
            'lines.*.packages' => 'embalagens recebidas',
            'lines.*.total_paid' => 'total pago',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Adicione pelo menos uma linha.',
            'lines.min' => 'Adicione pelo menos uma linha.',
        ];
    }

    /**
     * The lines as database values: units received is the packages times the
     * Product's package content.
     *
     * @return list<array{product_id: int, units_received: int, total_paid: int}>
     */
    public function lineAttributes(): array
    {
        /** @var array<int, array<string, string>> $lines */
        $lines = $this->validated('lines');
        $products = Product::withTrashed()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');

        return array_map(fn (array $line): array => [
            'product_id' => (int) $line['product_id'],
            'units_received' => (int) $line['packages'] * $products[(int) $line['product_id']]->content_quantity,
            'total_paid' => (int) Format::parseThousandths($line['total_paid']),
        ], array_values($lines));
    }
}
