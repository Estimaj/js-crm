<?php

namespace App\Services\Stock;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saving, confirming and deleting Purchases. Stock enters only when a Purchase
 * is confirmed, and deleting a confirmed one gives it back (ADR 0003).
 */
final class PurchaseDeskService
{
    public function __construct(private readonly StockLedgerService $ledger) {}

    /**
     * Creates a Purchase under review with its lines, in one transaction. No
     * stock moves until it is confirmed.
     *
     * @param  array<string, mixed>  $attributes  Supplier and date.
     * @param  list<array<string, int>>  $lines
     */
    public function create(array $attributes, array $lines): Purchase
    {
        return DB::transaction(function () use ($attributes, $lines): Purchase {
            $purchase = Purchase::query()->create($attributes);
            $purchase->lines()->createMany($lines);

            return $purchase;
        });
    }

    /**
     * Replaces the header and lines of a Purchase under review. Refused once
     * it is confirmed.
     *
     * @param  array<string, mixed>  $attributes  Supplier and date.
     * @param  list<array<string, int>>  $lines
     */
    public function update(Purchase $purchase, array $attributes, array $lines): void
    {
        DB::transaction(function () use ($purchase, $attributes, $lines): void {
            // Re-read under a lock so a concurrent confirm cannot slip in
            // between the check and the replacement of the lines.
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            abort_if($locked->isConfirmed(), 403, 'Uma compra confirmada já não pode ser alterada.');

            $locked->update($attributes);
            $locked->lines()->delete();
            $locked->lines()->createMany($lines);
        });
    }

    /**
     * Confirms a Purchase under review: sets each line's unit cost and creates
     * one inbound movement per line, all in one transaction. Returns false
     * when it was already confirmed or has no lines.
     */
    public function confirm(Purchase $purchase, User $by): bool
    {
        return DB::transaction(function () use ($purchase, $by): bool {
            $locked = Purchase::query()->lockForUpdate()->find($purchase->id);

            if ($locked === null || $locked->isConfirmed()) {
                return false;
            }

            $lines = $locked->lines()->get();

            if ($lines->isEmpty()) {
                return false;
            }

            $now = now();

            foreach ($lines as $line) {
                $unitCost = self::unitCost((int) $line->total_paid, (int) $line->units_received);
                $line->update(['unit_cost' => $unitCost]);

                StockMovement::query()->create([
                    'product_id' => $line->product_id,
                    'type' => StockMovementType::Inbound->value,
                    'quantity' => $line->units_received,
                    'unit_cost' => $unitCost,
                    'total_cost' => $line->total_paid,
                    'purchase_line_id' => $line->id,
                    'created_by' => $by->id,
                    'occurred_at' => $now,
                ]);
            }

            $locked->forceFill(['status' => PurchaseStatus::Confirmed->value, 'confirmed_at' => $now])->save();
            $purchase->refresh();

            return true;
        });
    }

    /**
     * Soft-deletes a Purchase. A confirmed one also gets a Reversal for each
     * of its inbound movements.
     */
    public function delete(Purchase $purchase, User $by): void
    {
        DB::transaction(function () use ($purchase, $by): void {
            // Re-read under a lock so a concurrent confirm cannot slip stock in
            // after this delete decided there was nothing to reverse.
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($purchase->isConfirmed()) {
                StockMovement::query()
                    ->where('type', StockMovementType::Inbound->value)
                    ->whereIn('purchase_line_id', $purchase->lines()->select('id'))
                    ->get()
                    ->each(fn (StockMovement $movement) => $this->ledger->reverse($movement, $by));
            }

            $purchase->delete();
        });
    }

    /**
     * Total paid divided by units received, in thousandths of a euro per base
     * unit, rounded half up.
     */
    public static function unitCost(int $totalPaid, int $unitsReceived): int
    {
        return intdiv($totalPaid * 1000 + intdiv($unitsReceived, 2), $unitsReceived);
    }
}
