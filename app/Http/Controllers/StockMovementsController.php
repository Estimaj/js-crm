<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockAdjustmentRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Stock\StockLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StockMovementsController extends Controller
{
    public function __construct(private readonly StockLedgerService $ledger) {}

    public function store(StockAdjustmentRequest $request, Product $product): RedirectResponse
    {
        $this->ledger->adjust($product, $request->signedQuantity(), $request->string('reason')->toString(), $request->user());

        return to_route('products.show', $product);
    }

    public function reverse(Request $request, Product $product, StockMovement $movement): RedirectResponse
    {
        abort_unless($movement->product_id === $product->id, 404);

        if ($this->ledger->reverse($movement, $request->user()) === null) {
            return to_route('products.show', $product)
                ->withErrors(['reversal' => 'Este movimento já foi revertido.']);
        }

        return to_route('products.show', $product);
    }
}
