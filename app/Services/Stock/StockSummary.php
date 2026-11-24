<?php

namespace App\Services\Stock;

use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\PurchaseLine;
use App\Support\Format;
use Carbon\CarbonImmutable;

/**
 * The three cards above the Produtos and Compras tabs.
 */
final class StockSummary
{
    /**
     * @return array{products: int, below_minimum: int, purchases_this_month: string}
     */
    public static function get(): array
    {
        $start = CarbonImmutable::now()->startOfMonth();

        // Only confirmed, undeleted Purchases count (the relation includes deleted ones).
        $spent = PurchaseLine::query()
            ->whereHas('purchase', fn ($query) => $query
                ->where('status', PurchaseStatus::Confirmed->value)
                ->whereNull('deleted_at')
                ->where('purchase_date', '>=', $start->toDateString())
                ->where('purchase_date', '<', $start->addMonth()->toDateString()))
            ->sum('total_paid');

        $products = Product::query()->withStock()->get();

        return [
            'products' => $products->count(),
            'below_minimum' => $products->filter(fn (Product $product) => $product->isLowStock())->count(),
            'purchases_this_month' => Format::money((int) $spent),
        ];
    }
}
