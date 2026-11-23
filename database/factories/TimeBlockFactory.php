<?php

namespace Database\Factories;

use App\Models\TimeBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeBlock>
 */
class TimeBlockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'starts_at' => '2026-11-23 14:00:00',
            'ends_at' => '2026-11-23 16:00:00',
            'reason' => null,
        ];
    }
}
