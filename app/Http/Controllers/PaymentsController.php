<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequest;
use App\Models\Appointment;
use App\Models\Payment;
use App\Services\Payments\PaymentsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Payments towards an Appointment, recorded and removed by the Staff member who booked it
 * (see PaymentsService).
 */
class PaymentsController extends Controller
{
    public function __construct(private readonly PaymentsService $payments) {}

    public function store(PaymentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->payments->record(
            $appointment,
            $request->user(),
            (int) $request->amount(),
            $request->string('method')->toString(),
            $request->string('received_on')->toString(),
        );

        return back();
    }

    public function destroy(Request $request, Appointment $appointment, Payment $payment): RedirectResponse
    {
        $this->payments->remove($appointment, $payment, $request->user());

        return back();
    }
}
