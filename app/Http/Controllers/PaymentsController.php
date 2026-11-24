<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequest;
use App\Models\Appointment;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Payments towards an Appointment, recorded and removed by the Staff member who booked it.
 */
class PaymentsController extends Controller
{
    public function store(PaymentRequest $request, Appointment $marcacao): RedirectResponse
    {
        $amount = (int) $request->amount();

        DB::transaction(function () use ($request, $marcacao, $amount): void {
            // Locked, so two requests cannot together pay more than the price.
            $locked = Appointment::query()->lockForUpdate()->findOrFail($marcacao->id);

            if ($amount > $locked->outstandingBalance()) {
                throw ValidationException::withMessages(['amount' => 'O valor excede o saldo em dívida.']);
            }

            $locked->payments()->create([
                'amount' => $amount,
                'method' => $request->string('method')->toString(),
                'received_on' => $request->string('received_on')->toString(),
                'recorded_by' => $request->user()->id,
            ]);
        });

        return back();
    }

    public function destroy(Appointment $marcacao, Payment $pagamento): RedirectResponse
    {
        Gate::authorize('removePayment', $marcacao);

        if ($pagamento->appointment_id !== $marcacao->id) {
            throw new NotFoundHttpException;
        }

        $pagamento->delete();

        return back();
    }
}
