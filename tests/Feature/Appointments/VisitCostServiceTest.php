<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Appointments\VisitCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitCostServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_visit_cost_is_labour_at_the_kept_hourly_rate_plus_the_stock_used_net_of_reversals(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $plain = Appointment::factory()->for($user)->create(['status' => 'completed', 'duration_minutes' => 60, 'hourly_rate' => 10_000]);
        $visit = Appointment::factory()->for($user)->create(['status' => 'completed', 'duration_minutes' => 30, 'hourly_rate' => 20_000]);

        $first = $this->movement($product, -10_000, ['type' => 'outbound', 'total_cost' => -4_000, 'appointment_id' => $visit->id]);
        $this->movement($product, 10_000, ['type' => 'reversal', 'total_cost' => 4_000, 'reverses_movement_id' => $first->id]);
        $this->movement($product, -10_000, ['type' => 'outbound', 'total_cost' => -5_000, 'appointment_id' => $visit->id]);

        $costs = (new VisitCostService)->costs(Appointment::query()->get(['id', 'duration_minutes', 'hourly_rate']));

        $this->assertSame(10_000, $costs[$plain->id]);
        $this->assertSame(15_000, $costs[$visit->id]); // 10 € of labour + 5 € of stock, the reversed 4 € left out
    }

    public function test_the_visit_cost_takes_a_fixed_number_of_queries(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        Appointment::factory()->for($user)->count(5)->create(['status' => 'completed'])->each(
            fn (Appointment $visit) => $this->movement($product, -1_000, ['type' => 'outbound', 'total_cost' => -500, 'appointment_id' => $visit->id]),
        );
        $visits = Appointment::query()->get(['id', 'price', 'duration_minutes', 'hourly_rate']);

        DB::enableQueryLog();
        (new VisitCostService)->margin($visits);

        $this->assertCount(1, DB::getQueryLog());
    }

    /** @param array<string, mixed> $attributes */
    private function movement(Product $product, int $quantity, array $attributes = []): StockMovement
    {
        return StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity' => $quantity,
            'created_by' => User::factory()->create()->id,
            'occurred_at' => now(),
            ...$attributes,
        ]);
    }
}
