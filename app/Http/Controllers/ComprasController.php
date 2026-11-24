<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Enums\QuantityUnit;
use App\Http\Requests\PurchaseRequest;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Services\Stock\PurchaseDesk;
use App\Services\Stock\StockSummary;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ComprasController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private readonly PurchaseDesk $desk) {}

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
                'total' => Format::money((int) $purchase->total),
            ]);

        return Inertia::render('compras/index', [
            'purchases' => $purchases,
            'status' => $status,
            'under_review_count' => Purchase::query()->where('status', PurchaseStatus::UnderReview->value)->count(),
            'summary' => StockSummary::get(),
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
        $purchase = DB::transaction(function () use ($request): Purchase {
            $purchase = Purchase::query()->create($request->safe()->only(['supplier_id', 'purchase_date']));
            $purchase->lines()->createMany($request->lineAttributes());

            return $purchase;
        });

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
                'confirmed_at' => $compra->confirmed_at === null ? null : Format::date($compra->confirmed_at),
                'total' => Format::money((int) $compra->lines->sum('total_paid')),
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
        DB::transaction(function () use ($request, $compra): void {
            // Re-read under a lock so a concurrent confirm cannot slip in
            // between the check and the replacement of the lines.
            $compra = Purchase::query()->lockForUpdate()->findOrFail($compra->id);
            abort_if($compra->isConfirmed(), 403, 'Uma compra confirmada já não pode ser alterada.');

            $compra->update($request->safe()->only(['supplier_id', 'purchase_date']));
            $compra->lines()->delete();
            $compra->lines()->createMany($request->lineAttributes());
        });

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
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $purchase?->supplier_id))
                ->withTrashed()
                ->orderBy('name')
                ->get(['id', 'name']),
            'products' => Product::query()
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', $productIds))
                ->withTrashed()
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
