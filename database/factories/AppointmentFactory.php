<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'user_id' => User::factory(),
            'service_id' => Service::factory(),
            // The category of the Service the Appointment is for.
            'service_category_id' => fn (array $attributes) => Service::withTrashed()->findOrFail($attributes['service_id'])->service_category_id,
            'starts_at' => '2026-11-23 10:00:00',
            'ends_at' => '2026-11-23 11:00:00',
            'status' => AppointmentStatus::Pending->value,
            'price' => 30_000,
            'duration_minutes' => 60,
            'hourly_rate' => 10_000,
        ];
    }
}
