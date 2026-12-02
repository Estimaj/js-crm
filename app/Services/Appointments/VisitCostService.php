<?php

namespace App\Services\Appointments;

use App\Enums\StockMovementType;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The Visit cost of Visits (Completed Appointments): their duration at the Hourly
 * rate the Appointment kept, plus the cost of the stock their completion used,
 * net of Reversals. The Visit margin is the price less this cost.
 */
final class VisitCostService
{
    /**
     * The Visit cost of each Visit, keyed by Appointment id, in a fixed number of queries.
     * The Appointments need their id, duration_minutes and hourly_rate loaded.
     *
     * @param  EloquentCollection<int, Appointment>  $visits
     * @return Collection<int, int>
     */
    public function costs(EloquentCollection $visits): Collection
    {
        // Outbound movements that were not reversed: a reopened and completed-again Visit counts its stock once.
        $stockCost = StockMovement::query()
            ->where('type', StockMovementType::Outbound->value)
            ->whereIn('appointment_id', $visits->modelKeys())
            ->whereDoesntHave('reversal')
            ->selectRaw('appointment_id, SUM(total_cost) as cost')
            ->groupBy('appointment_id')
            ->pluck('cost', 'appointment_id');

        return $visits->mapWithKeys(fn (Appointment $visit) => [
            $visit->id => Service::labourCost($visit->duration_minutes, $visit->hourly_rate)
                - (int) ($stockCost[$visit->id] ?? 0), // outbound costs are stored negative
        ]);
    }

    /**
     * The Visit margins of the Visits added up: price less Visit cost.
     * The Appointments also need their price loaded.
     *
     * @param  EloquentCollection<int, Appointment>  $visits
     */
    public function margin(EloquentCollection $visits): int
    {
        $costs = $this->costs($visits);

        return $visits->sum(fn (Appointment $visit) => $visit->price - $costs[$visit->id]);
    }
}
