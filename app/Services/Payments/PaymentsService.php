<?php

namespace App\Services\Payments;

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Records and removes Payments towards an Appointment. Only the Staff member
 * who booked it can, and a Payment never takes the total past the Outstanding
 * balance. Payments stay rows (ADR 0004).
 */
final class PaymentsService
{
    /** @param  int  $amount  Thousandths. */
    public function record(Appointment $appointment, User $by, int $amount, string $method, string $receivedOn): Payment
    {
        Gate::forUser($by)->authorize('recordPayment', $appointment);

        return DB::transaction(function () use ($appointment, $by, $amount, $method, $receivedOn): Payment {
            // Locked, so two requests cannot together pay more than the price.
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($amount > $locked->outstandingBalance()) {
                throw ValidationException::withMessages(['amount' => 'O valor excede o saldo em dívida.']);
            }

            return $locked->payments()->create([
                'amount' => $amount,
                'method' => $method,
                'received_on' => $receivedOn,
                'recorded_by' => $by->id,
            ]);
        });
    }

    public function remove(Appointment $appointment, Payment $payment, User $by): void
    {
        Gate::forUser($by)->authorize('removePayment', $appointment);

        if ($payment->appointment_id !== $appointment->id) {
            throw new NotFoundHttpException;
        }

        $payment->delete();
    }
}
