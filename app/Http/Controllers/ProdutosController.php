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

class ProdutosController extends Controller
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

        return Inertia::render('produtos/index', [
            'products' => $products,
            'search' => $search,
            'summary' => StockSummaryService::get(),
        ]);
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

        return Inertia::render('produtos/show', [
            'cost_history' => $this->figures->costHistory($produto, $unit),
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
