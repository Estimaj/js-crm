<?php

namespace App\Services\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Books an Appointment for a Staff member. It starts Confirmed and copies the
 * Service's category, price and duration and the current Hourly rate. A new Client can be
 * created in the same step.
 */
final class BookingService
{
    /**
     * The category an Appointment has once it is edited to the given Service:
     * its own while the Service stays the same, the new Service's when it changes.
     */
    public function categoryAfterEdit(Appointment $appointment, int $serviceId): int
    {
        if ($serviceId === $appointment->service_id) {
            return $appointment->service_category_id;
        }

        return Service::withTrashed()->findOrFail($serviceId)->service_category_id;
    }

    /**
     * What "+ Adicionar serviço" needs to continue for the same Client when the
     * Appointment ends: the Client, and the date and time it ends. Null when it
     * ends on a later day than it starts, as one ending at 24:00 does, because
     * the grid's day has no room left to continue.
     *
     * @return array{client_id: int, date: string, start_time: string}|null
     */
    public function nextAppointment(Appointment $appointment): ?array
    {
        if (! $appointment->ends_at->isSameDay($appointment->starts_at)) {
            return null;
        }

        return [
            'client_id' => $appointment->client_id,
            'date' => $appointment->ends_at->toDateString(),
            'start_time' => $appointment->ends_at->format('H:i'),
        ];
    }

    public function book(
        User $by,
        Service $service,
        CarbonImmutable $startsAt,
        ?int $duration,
        ?int $price,
        ?int $clientId,
        ?string $newClientName,
        ?string $newClientPhone,
        ?string $colourFormula,
        ?string $notes,
    ): Appointment {
        $duration ??= $service->duration_minutes;

        return DB::transaction(function () use ($by, $service, $startsAt, $duration, $price, $clientId, $newClientName, $newClientPhone, $colourFormula, $notes): Appointment {
            $client = $clientId !== null
                ? Client::query()->findOrFail($clientId)
                : Client::query()->create([
                    'name' => trim((string) $newClientName),
                    'phone' => $newClientPhone,
                ]);

            return Appointment::query()->create([
                'client_id' => $client->id,
                'user_id' => $by->id,
                'service_id' => $service->id,
                'service_category_id' => $service->service_category_id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($duration),
                'status' => AppointmentStatus::Confirmed->value,
                'price' => $price ?? $service->price,
                'duration_minutes' => $duration,
                'hourly_rate' => Setting::current()->hourly_rate,
                // Left blank, a Service that uses it starts with the Client colour formula.
                'colour_formula' => $colourFormula
                    ?? ($service->uses_colour_formula ? $client->colour_formula : null),
                'notes' => $notes,
            ]);
        });
    }
}
