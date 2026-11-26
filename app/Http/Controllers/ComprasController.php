<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Enums\QuantityUnit;
use App\Http\Requests\PurchaseRequest;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Services\Stock\PurchaseDeskService;
use App\Services\Stock\PurchaseTotalsService;
use App\Services\Stock\StockSummaryService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ComprasController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private readonly PurchaseDeskService $desk) {}

    /**
     * Purchases under review come first, so they are easy to find; the
     * `estado` filter narrows the list to one status.
     */
    public function index(Request $request): Response
    {
        $status = $request->string('estado')->toString();
        $status = PurchaseStatus::tryFrom($status)->value ?? '';

        $purchases = Purchase::query()
            ->with('supplier')
            ->withSum('lines as total', 'total_paid')
            ->withCount('lines')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByRaw("status = '".PurchaseStatus::UnderReview->value."' desc")
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'date' => Format::date($purchase->purchase_date),
                'supplier' => $purchase->supplier->name,
                'status' => $purchase->status,
                'lines' => $purchase->lines_count,
                'total' => Format::money(PurchaseTotalsService::listed($purchase)),
            ]);

        return Inertia::render('compras/index', [
            'purchases' => $purchases,
            'status' => $status,
            'under_review_count' => Purchase::query()->where('status', PurchaseStatus::UnderReview->value)->count(),
            'summary' => StockSummaryService::get(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('compras/form', [
            'purchase' => null,
            'supplier_id' => $request->integer('fornecedor') ?: null,
            ...$this->formOptions(),
        ]);
    }

    public function store(PurchaseRequest $request): RedirectResponse
    {
        $purchase = $this->desk->create($request->safe()->only(['supplier_id', 'purchase_date', 'vat_rate']), $request->lineAttributes());

        return to_route('compras.show', $purchase);
    }

    public function show(Purchase $compra): Response
    {
        $compra->load(['supplier', 'lines.product']);

        return Inertia::render('compras/show', [
            'purchase' => [
                'id' => $compra->id,
                'date' => Format::date($compra->purchase_date),
                'supplier' => ['id' => $compra->supplier->id, 'name' => $compra->supplier->name],
                'status' => $compra->status,
                'vat_rate' => $compra->vat_rate,
                'confirmed_at' => $compra->confirmed_at === null ? null : Format::date($compra->confirmed_at),
                'total' => Format::money(PurchaseTotalsService::of($compra)),
                'lines' => $compra->lines->map(function (PurchaseLine $line) {
                    $unit = QuantityUnit::from($line->product->unit);

                    return [
                        'id' => $line->id,
                        'product' => ['id' => $line->product->id, 'name' => $line->product->name],
                        'received' => Format::quantity((int) $line->units_received, $unit),
                        'total_paid' => Format::money((int) $line->total_paid),
                        'unit_cost' => $line->unit_cost === null ? null : Format::unitCost($line->unit_cost, $unit),
                    ];
                })->values(),
            ],
        ]);
    }

    public function edit(Purchase $compra): Response|RedirectResponse
    {
        if ($compra->isConfirmed()) {
            return to_route('compras.show', $compra);
        }

        $compra->load('lines.product');

        return Inertia::render('compras/form', [
            'purchase' => [
                'id' => $compra->id,
                'supplier_id' => $compra->supplier_id,
                'purchase_date' => $compra->purchase_date->toDateString(),
                'vat_rate' => $compra->vat_rate,
                'lines' => $compra->lines->map(fn (PurchaseLine $line) => [
                    'product_id' => $line->product_id,
                    'packages' => (string) intdiv((int) $line->units_received, $line->product->content_quantity),
                    'total_paid' => Format::moneyInput((int) $line->total_paid),
                ])->values(),
            ],
            'supplier_id' => null,
            ...$this->formOptions($compra),
        ]);
    }

    /**
     * Lines can only change while the Purchase is under review.
     */
    public function update(PurchaseRequest $request, Purchase $compra): RedirectResponse
    {
        $this->desk->update($compra, $request->safe()->only(['supplier_id', 'purchase_date', 'vat_rate']), $request->lineAttributes());

        return to_route('compras.show', $compra);
    }

    public function confirm(Request $request, Purchase $compra): RedirectResponse
    {
        if (! $this->desk->confirm($compra, $request->user())) {
            return to_route('compras.show', $compra)
                ->withErrors(['confirm' => 'Esta compra não pode ser confirmada.']);
        }

        return to_route('compras.show', $compra);
    }

    /**
     * Soft-deletes the Purchase. A confirmed one gives its stock back.
     */
    public function destroy(Request $request, Purchase $compra): RedirectResponse
    {
        $this->desk->delete($compra, $request->user());

        return to_route('compras.index');
    }

    /**
     * Suppliers and Products to pick from. The Purchase being edited keeps
     * its own archived ones selectable.
     *
     * @return array<string, mixed>
     */
    private function formOptions(?Purchase $purchase = null): array
    {
        $productIds = $purchase?->lines->pluck('product_id')->all() ?? [];

        return [
            'suppliers' => Supplier::query()
                ->selectable($purchase?->supplier_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'products' => Product::query()
                ->selectable($productIds)
                ->orderBy('name')
                ->get()
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'package' => Format::quantity($product->content_quantity, QuantityUnit::from($product->unit)),
                ]),
        ];
    }
}
