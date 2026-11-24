<?php

namespace App\Services\Agenda;

use App\Enums\AppointmentStatus;
use App\Enums\StockMovementType;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * Moves an Appointment between statuses. Entering Completed (a Visit) uses up
 * the Service's Products and saves the Colour formula on the Client; leaving it
 * undoes both (ADR 0003).
 */
final class StatusDesk
{
    public function __construct(private readonly StockLedger $ledger) {}

    public function change(Appointment $appointment, string $status, User $by): void
    {
        DB::transaction(function () use ($appointment, $status, $by): void {
            // Re-read under a lock so two requests cannot both enter or leave Completed.
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $from = $locked->status;

            if ($from === $status) {
                return;
            }

            $locked->update(['status' => $status]);

            if ($status === AppointmentStatus::Completed->value) {
                $this->complete($locked, $by);
            } elseif ($from === AppointmentStatus::Completed->value) {
                $this->uncomplete($locked, $by);
            }

            $appointment->refresh();
        });
    }

    private function complete(Appointment $appointment, User $by): void
    {
        $service = $appointment->service()->first();

        foreach ($service->serviceProducts()->with('product')->orderBy('id')->get() as $line) {
            $this->ledger->consume($line->product, $line->quantity, $appointment, $by);
        }

        if ($service->uses_colour_formula && $appointment->colour_formula !== null) {
            // The Client keeps the formula of the most recent Visit, which may not be this one.
            $this->restoreClientFormula($appointment);
        }
    }

    private function uncomplete(Appointment $appointment, User $by): void
    {
        StockMovement::query()
            ->where('type', StockMovementType::Outbound->value)
            ->where('appointment_id', $appointment->id)
            ->orderBy('id')
            ->get()
            ->each(fn (StockMovement $movement) => $this->ledger->reverse($movement, $by));

        // Only a Visit that set the Client's formula may take it away again.
        $service = $appointment->service()->withTrashed()->first();

        if ($service?->uses_colour_formula && $appointment->colour_formula !== null) {
            $this->restoreClientFormula($appointment);
        }
    }

    /** The Client colour formula comes from the most recent Visit that set one; none leaves the Client without. */
    private function restoreClientFormula(Appointment $appointment): void
    {
        $latest = Appointment::query()
            ->where('client_id', $appointment->client_id)
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNotNull('colour_formula')
            ->whereHas('service', fn ($query) => $query->withTrashed()->where('uses_colour_formula', true))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();

        $this->setClientFormula($appointment->client_id, $latest?->colour_formula);
    }

    private function setClientFormula(int $clientId, ?string $formula): void
    {
        Client::query()->withTrashed()->whereKey($clientId)->update(['colour_formula' => $formula]);
    }
}
