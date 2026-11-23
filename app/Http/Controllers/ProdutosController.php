<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Support\Format;
use App\Support\QuantityUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProdutosController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $products = Product::query()
            ->withStock()
            ->when($search !== '', fn ($query) => $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']))
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) {
                $unit = QuantityUnit::from($product->unit);

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'unit' => $product->unit,
                    'cost_per_unit' => Format::unitCost($product->cost_per_unit, $unit),
                    'stock' => Format::quantity((int) $product->stock, $unit),
                    'minimum_quantity' => Format::quantity($product->minimum_quantity, $unit),
                    'low_stock' => $product->isLowStock(),
                ];
            });

        return Inertia::render('produtos/index', [
            'products' => $products,
            'search' => $search,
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
