<?php

namespace App\Http\Controllers;

use App\Enums\QuantityUnit;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Stock\ProductFiguresService;
use App\Services\Stock\StockSummaryService;
use App\Support\Format;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductsController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private readonly ProductFiguresService $figures) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $products = Product::query()
            ->withStock()
            ->when($search !== '', fn ($query) => $query->whereRaw("name LIKE ? ESCAPE '!'", [Like::contains($search)]))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $rows = $this->figures->rows($products->items());
        $products->through(fn (Product $product) => $rows[$product->id]);

        return Inertia::render('products/index', [
            'products' => $products,
            'search' => $search,
            'summary' => StockSummaryService::get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/form', ['product' => null]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        Product::query()->create($request->productAttributes());

        return to_route('products.index');
    }

    public function show(Product $product): Response
    {
        $unit = QuantityUnit::from($product->unit);
        $product->loadSum('stockMovements as stock', 'quantity');

        $reversedIds = $product->stockMovements()->whereNotNull('reverses_movement_id')->pluck('reverses_movement_id')->all();

        $movements = $product->stockMovements()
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

        return Inertia::render('products/show', [
            'cost_history' => $this->figures->costHistory($product, $unit),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => Format::quantity((int) $product->stock, $unit),
                'minimum_quantity' => Format::quantity($product->minimum_quantity, $unit),
                'low_stock' => $product->isLowStock(),
                'unit_label' => $unit->label(),
            ],
            'movements' => $movements,
        ]);
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('products/form', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'unit' => $product->unit,
                'content_quantity' => Format::thousandthsToDecimal($product->content_quantity),
                'total_cost' => Format::moneyInput($product->total_cost),
                'minimum_quantity' => Format::thousandthsToDecimal($product->minimum_quantity),
            ],
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->productAttributes());

        return to_route('products.index');
    }

    /**
     * Archives the Product: it leaves the list, its history stays.
     */
    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return to_route('products.index');
    }
}
