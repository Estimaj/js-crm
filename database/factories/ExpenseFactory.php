<?php

namespace Database\Factories;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'description' => fake()->words(3, true),
            'amount' => 10_000,
            'date' => now()->toDateString(),
            'vat_rate' => 23,
            'kind' => ExpenseKind::Other,
            'status' => ExpenseStatus::Pending,
            'paid_at' => null,
        ];
    }

    public function fixed(): static
    {
        return $this->state(['kind' => ExpenseKind::Fixed]);
    }

    public function variable(): static
    {
        return $this->state(['kind' => ExpenseKind::Variable]);
    }

    public function other(): static
    {
        return $this->state(['kind' => ExpenseKind::Other]);
    }

    public function paid(): static
    {
        return $this->state(['status' => ExpenseStatus::Paid, 'paid_at' => now()]);
    }

    public function pending(): static
    {
        return $this->state(['status' => ExpenseStatus::Pending, 'paid_at' => null]);
    }
}
