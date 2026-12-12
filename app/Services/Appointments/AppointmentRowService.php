<?php

namespace App\Services\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Support\Format;

/**
 * The one place an Appointment becomes a row for a page. The Appointments grid, the
 * Dashboard's Today list and the Client's history each add what they show.
 */
final class AppointmentRowService
{
    /** @return array<string, mixed> */
    public function gridRow(Appointment $appointment, int $lane, int $lanes): array
    {
        $outstanding = max(0, $appointment->outstandingBalance());

        return [
            'id' => $appointment->id,
            'date' => $appointment->starts_at->toDateString(),
            'start' => $appointment->starts_at->hour * 60 + $appointment->starts_at->minute,
            'duration_minutes' => $appointment->duration_minutes,
            'lane' => $lane,
            'lanes' => $lanes,
            'status' => $appointment->status,
            'client_id' => $appointment->client_id,
            'client_name' => $appointment->client->name,
            'service_id' => $appointment->service_id,
            'service_name' => $appointment->service->name,
            // The category the Appointment was booked with, which the edit form shows for an archived Service.
            'service_category_name' => $appointment->serviceCategory->name,
            'time' => $this->time($appointment),
            'price' => Format::moneyInput($appointment->price),
            'price_label' => Format::money($appointment->price),
            'uses_colour_formula' => $appointment->service->uses_colour_formula,
            'colour_formula' => $appointment->colour_formula,
            'notes' => $appointment->notes,
            'payments' => $appointment->payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'amount_label' => Format::money($payment->amount),
                'method' => $payment->method,
                'received_on' => Format::date($payment->received_on),
                'recorded_by' => $payment->recorder->name,
            ])->values(),
            'outstanding' => Format::moneyInput($outstanding),
            'outstanding_label' => Format::money($outstanding),
            'is_paid' => $appointment->outstandingBalance() <= 0,
        ];
    }

    /** @return array<string, mixed> */
    public function today(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'time' => $this->time($appointment),
            'client_id' => $appointment->client_id,
            'client_name' => $appointment->client->name,
            'service_name' => $appointment->service->name,
            'status' => $appointment->status,
            'status_label' => AppointmentStatus::from($appointment->status)->label(),
        ];
    }

    /** @return array<string, mixed> */
    public function historyRow(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'date' => Format::date($appointment->starts_at),
            'time' => $this->time($appointment),
            'service' => $appointment->service->name,
            'status' => $appointment->status,
            'price_label' => Format::money($appointment->price),
        ];
    }

    private function time(Appointment $appointment): string
    {
        return $appointment->starts_at->format('H:i');
    }
}
