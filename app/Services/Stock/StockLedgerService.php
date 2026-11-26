<?php

namespace App\Services\Stock;

use App\Enums\StockMovementType;
use App\Models\Appointment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Writes to the append-only stock ledger (ADR 0003). Movements are only ever
 * inserted: a mistake is undone with a Reversal, never by editing or deleting.
 */
final class StockLedgerService
{
    /**
     * Records a manual adjustment. The quantity is signed, in thousandths, and
     * the Product's current cost per unit is copied onto the movement.
     */
    public function adjust(Product $product, int $quantity, string $reason, User $by): StockMovement
    {
        $unitCost = $product->cost_per_unit;

        return StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => StockMovementType::Adjustment->value,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'total_cost' => self::signedTotal($quantity, $unitCost),
            'reason' => $reason,
            'created_by' => $by->id,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Records the quantity (thousandths, positive) of a Product used up in a
     * Completed Appointment, with the Product's current cost per unit copied on.
     */
    public function consume(Product $product, int $quantity, Appointment $appointment, User $by): StockMovement
    {
        $unitCost = $product->cost_per_unit;

        return StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => StockMovementType::Outbound->value,
            'quantity' => -$quantity,
            'unit_cost' => $unitCost,
            'total_cost' => self::signedTotal(-$quantity, $unitCost),
            'appointment_id' => $appointment->id,
            'created_by' => $by->id,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Cancels a movement with an opposite one that points at it. Returns null
     * when the movement was already reversed.
     */
    public function reverse(StockMovement $original, User $by): ?StockMovement
    {
        if (StockMovement::query()->where('reverses_movement_id', $original->id)->exists()) {
            return null;
        }

        try {
            return DB::transaction(fn (): StockMovement => StockMovement::query()->create([
                'product_id' => $original->product_id,
                'type' => StockMovementType::Reversal->value,
                'quantity' => -$original->quantity,
                'unit_cost' => $original->unit_cost,
                'total_cost' => $original->total_cost === null ? null : -$original->total_cost,
                'reverses_movement_id' => $original->id,
                'created_by' => $by->id,
                'occurred_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request reversed it first; the unique index decides.
            return null;
        }
    }

    /**
     * Quantity (thousandths) times unit cost (thousandths of a euro per base
     * unit), as thousandths of a euro, rounded half away from zero.
     */
    private static function signedTotal(int $quantity, int $unitCost): int
    {
        $total = intdiv(abs($quantity) * $unitCost + 500, 1000);

        return $quantity < 0 ? -$total : $total;
    }
}
