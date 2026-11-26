<?php

namespace App\Services\Stock;

use App\Enums\QuantityUnit;
use App\Models\Product;
use App\Models\PurchaseLine;
use App\Support\Format;

/**
 * What the Produtos pages calculate from a Product's Purchases: the last Purchase
 * on the list and the cost history on its page. Only confirmed, undeleted Purchases count.
 */
final class ProductFiguresService
{
    /**
     * The list rows for one page of Products. Needs `stock` summed on each Product.
     *
     * @param  iterable<Product>  $products
     * @return array<int, array<string, mixed>> keyed by Product id
     */
    public function rows(iterable $products): array
    {
        $ids = collect($products)->pluck('id')->all();
        $lastPurchases = $this->lastPurchases($ids);
        $rows = [];

        foreach ($products as $product) {
            $unit = QuantityUnit::from($product->unit);
            $line = $lastPurchases[$product->id] ?? null;

            $rows[$product->id] = [
                'id' => $product->id,
                'name' => $product->name,
                'unit' => $product->unit,
                'cost_per_unit' => Format::unitCost($product->cost_per_unit, $unit),
                'stock' => Format::quantity((int) $product->stock, $unit),
                'minimum_quantity' => Format::quantity($product->minimum_quantity, $unit),
                'low_stock' => $product->isLowStock(),
                'last_purchase' => $line === null ? null : implode(' · ', [
                    Format::date($line->purchase->purchase_date),
                    Format::quantity((int) $line->units_received, $unit),
                    Format::money((int) $line->total_paid),
                ]),
            ];
        }

        return $rows;
    }

    /**
     * What each Purchase paid per unit, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function costHistory(Product $product, QuantityUnit $unit): array
    {
        return PurchaseLine::query()
            ->where('product_id', $product->id)
            ->whereHas('purchase', fn ($query) => $query->confirmed())
            ->with('purchase.supplier')
            ->get()
            ->sortByDesc(fn (PurchaseLine $line) => [$line->purchase->purchase_date->toDateString(), $line->id])
            ->map(fn (PurchaseLine $line) => [
                'id' => $line->id,
                'purchase_id' => $line->purchase_id,
                'date' => Format::date($line->purchase->purchase_date),
                'supplier' => $line->purchase->supplier->name,
                'unit_cost' => Format::unitCost((int) $line->unit_cost, $unit),
            ])
            ->values()
            ->all();
    }

    /**
     * The latest line of a confirmed, undeleted Purchase for each Product.
     *
     * @param  list<int>  $productIds
     * @return array<int, PurchaseLine>
     */
    private function lastPurchases(array $productIds): array
    {
        return PurchaseLine::query()
            ->whereIn('product_id', $productIds)
            ->whereHas('purchase', fn ($query) => $query->confirmed())
            ->with('purchase')
            ->get()
            ->sortByDesc(fn (PurchaseLine $line) => [$line->purchase->purchase_date->toDateString(), $line->purchase_id, $line->id])
            ->unique('product_id')
            ->keyBy('product_id')
            ->all();
    }
}
