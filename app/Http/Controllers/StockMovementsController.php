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

    public function store(StockAdjustmentRequest $request, Product $produto): RedirectResponse
    {
        $this->ledger->adjust($produto, $request->signedQuantity(), $request->string('reason')->toString(), $request->user());

        return to_route('produtos.show', $produto);
    }

    public function reverse(Request $request, Product $produto, StockMovement $movimento): RedirectResponse
    {
        abort_unless($movimento->product_id === $produto->id, 404);

        if ($this->ledger->reverse($movimento, $request->user()) === null) {
            return to_route('produtos.show', $produto)
                ->withErrors(['reversal' => 'Este movimento já foi revertido.']);
        }

        return to_route('produtos.show', $produto);
    }
}
