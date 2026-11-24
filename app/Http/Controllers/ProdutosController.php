<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Enums\QuantityUnit;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\StockMovement;
use App\Stock\StockSummary;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProdutosController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $products = Product::query()
            ->withStock()
            ->when($search !== '', fn ($query) => $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $lastPurchases = $this->lastPurchases($products->pluck('id')->all());

        $products->through(function (Product $product) use ($lastPurchases) {
            $unit = QuantityUnit::from($product->unit);
            $line = $lastPurchases[$product->id] ?? null;

            return [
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
        });

        return Inertia::render('produtos/index', [
            'products' => $products,
            'search' => $search,
            'summary' => StockSummary::get(),
        ]);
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
            ->whereHas('purchase', fn ($query) => $query->where('status', PurchaseStatus::Confirmed->value)->whereNull('deleted_at'))
            ->with('purchase')
            ->get()
            ->sortByDesc(fn (PurchaseLine $line) => [$line->purchase->purchase_date->toDateString(), $line->purchase_id, $line->id])
            ->unique('product_id')
            ->keyBy('product_id')
            ->all();
    }

    public function create(): Response
    {
        return Inertia::render('produtos/form', ['product' => null]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        Product::query()->create($request->productAttributes());

        return to_route('produtos.index');
    }

    public function show(Product $produto): Response
    {
        $unit = QuantityUnit::from($produto->unit);
        $produto->loadSum('stockMovements as stock', 'quantity');

        $reversedIds = $produto->stockMovements()->whereNotNull('reverses_movement_id')->pluck('reverses_movement_id')->all();

        $movements = $produto->stockMovements()
            ->with('creator')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (StockMovement $movement) => [
                'id' => $movement->id,
                'date' => Format::date($movement->occurred_at),
                'type' => $movement->type,
                'quantity' => ($movement->quantity > 0 ? '+' : '').Format::quantity($movement->quantity, $unit),
                'cost' => $movement->total_cost === null ? null : Format::money($movement->total_cost),
                'reason' => $movement->reason,
                'recorded_by' => $movement->creator->name,
                'reverses_movement_id' => $movement->reverses_movement_id,
                'reversed' => in_array($movement->id, $reversedIds, true),
            ]);

        // Cost history: what each confirmed, undeleted Purchase paid per unit.
        $costHistory = PurchaseLine::query()
            ->where('product_id', $produto->id)
            ->whereHas('purchase', fn ($query) => $query->where('status', PurchaseStatus::Confirmed->value)->whereNull('deleted_at'))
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
            ->values();

        return Inertia::render('produtos/show', [
            'cost_history' => $costHistory,
            'product' => [
                'id' => $produto->id,
                'name' => $produto->name,
                'stock' => Format::quantity((int) $produto->stock, $unit),
                'minimum_quantity' => Format::quantity($produto->minimum_quantity, $unit),
                'low_stock' => $produto->isLowStock(),
                'unit_label' => $unit->label(),
            ],
            'movements' => $movements,
        ]);
    }

    public function edit(Product $produto): Response
    {
        return Inertia::render('produtos/form', [
            'product' => [
                'id' => $produto->id,
                'name' => $produto->name,
                'unit' => $produto->unit,
                'content_quantity' => Format::thousandthsToDecimal($produto->content_quantity),
                'total_cost' => Format::moneyInput($produto->total_cost),
                'minimum_quantity' => Format::thousandthsToDecimal($produto->minimum_quantity),
            ],
        ]);
    }

    public function update(ProductRequest $request, Product $produto): RedirectResponse
    {
        $produto->update($request->productAttributes());

        return to_route('produtos.index');
    }

    /**
     * Archives the Product: it leaves the list, its history stays.
     */
    public function destroy(Product $produto): RedirectResponse
    {
        $produto->delete();

        return to_route('produtos.index');
    }
}
