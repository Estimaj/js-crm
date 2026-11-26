<?php

namespace App\Services\Stock;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\Format;
use Illuminate\Support\Collection;

/**
 * What the Supplier page calculates: its Purchases and what each one cost.
 */
final class SupplierFiguresService
{
    /**
     * @return Collection<int, array{id: int, date: string, status: string, total: string}>
     */
    public function purchases(Supplier $supplier): Collection
    {
        return $supplier->purchases()
            ->withSum('lines as total', 'total_paid')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'date' => Format::date($purchase->purchase_date),
                'status' => $purchase->status,
                'total' => Format::money(PurchaseTotalsService::listed($purchase)),
            ]);
    }
}
