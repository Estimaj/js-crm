<?php

namespace Database\Factories;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use App\Models\Obligation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Obligation>
 */
class ObligationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ObligationType::Other,
            'description' => fake()->words(3, true),
            'due_date' => now()->addMonth()->toDateString(),
            'amount' => 10_000,
            'status' => ObligationStatus::Todo,
        ];
    }

    public function iva(): static
    {
        return $this->state(['type' => ObligationType::Iva]);
    }

    public function socialSecurity(): static
    {
        return $this->state(['type' => ObligationType::SocialSecurity]);
    }

    public function irs(): static
    {
        return $this->state(['type' => ObligationType::Irs]);
    }

    public function other(): static
    {
        return $this->state(['type' => ObligationType::Other]);
    }

    public function todo(): static
    {
        return $this->state(['status' => ObligationStatus::Todo]);
    }

    public function done(): static
    {
        return $this->state(['status' => ObligationStatus::Done]);
    }

    public function withoutAmount(): static
    {
        return $this->state(['amount' => null]);
    }
}
