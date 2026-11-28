<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Product;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    private function set(Appointment $appointment, string $status): void
    {
        $this->actingAs($this->user)
            ->post('/appointments/'.$appointment->id.'/status', ['status' => $status])
            ->assertSessionHasNoErrors();
    }

    /** @return array{0: Service, 1: Product, 2: Product} */
    private function serviceWithProducts(bool $colour = false): array
    {
        $service = Service::factory()->create(['uses_colour_formula' => $colour]);
        $a = Product::factory()->create(['content_quantity' => 100_000, 'total_cost' => 10_000]); // 100 per unit
        $b = Product::factory()->create(['content_quantity' => 50_000, 'total_cost' => 20_000]); // 400 per unit
        $service->serviceProducts()->create(['product_id' => $a->id, 'quantity' => 30_000]);
        $service->serviceProducts()->create(['product_id' => $b->id, 'quantity' => 10_000]);

        return [$service, $a, $b];
    }

    /** @param  array<string, mixed>  $overrides */
    private function appointment(Service $service, array $overrides = []): Appointment
    {
        return Appointment::factory()->create(array_merge(['user_id' => $this->user->id, 'service_id' => $service->id], $overrides));
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $appointment = Appointment::factory()->create();

        $this->post('/appointments/'.$appointment->id.'/status', ['status' => 'confirmed'])->assertRedirect('/login');
    }

    public function test_it_confirms_cancels_and_marks_no_show_without_touching_stock(): void
    {
        [$service] = $this->serviceWithProducts();
        $appointment = $this->appointment($service);

        foreach (['confirmed', 'cancelled', 'no_show', 'pending'] as $status) {
            $this->set($appointment, $status);
            $this->assertSame($status, $appointment->fresh()->status);
        }

        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_there_is_no_paid_status(): void
    {
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)
            ->post('/appointments/'.$appointment->id.'/status', ['status' => 'paid'])
            ->assertSessionHasErrors('status');

        $this->assertSame('pending', $appointment->fresh()->status);
    }

    public function test_another_staff_members_appointment_is_not_found(): void
    {
        $appointment = Appointment::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)
            ->post('/appointments/'.$appointment->id.'/status', ['status' => 'confirmed'])
            ->assertNotFound();

        $this->assertSame('pending', $appointment->fresh()->status);
    }

    public function test_completing_uses_up_each_product_with_the_current_cost_per_unit(): void
    {
        [$service, $a, $b] = $this->serviceWithProducts();
        $appointment = $this->appointment($service);

        $this->set($appointment, 'completed');

        $this->assertSame('completed', $appointment->fresh()->status);
        $movements = StockMovement::query()->where('appointment_id', $appointment->id)->get();
        $this->assertCount(2, $movements);
        $this->assertTrue($movements->every(fn (StockMovement $m) => $m->type === 'outbound' && $m->created_by === $this->user->id));

        $first = $movements->firstWhere('product_id', $a->id);
        $this->assertSame(-30_000, $first->quantity);
        $this->assertSame(100, $first->unit_cost);
        $this->assertSame(-3_000, $first->total_cost);

        $second = $movements->firstWhere('product_id', $b->id);
        $this->assertSame(-10_000, $second->quantity);
        $this->assertSame(400, $second->unit_cost);
        $this->assertSame(-4_000, $second->total_cost);
    }

    public function test_completing_twice_does_not_use_the_products_twice(): void
    {
        [$service] = $this->serviceWithProducts();
        $appointment = $this->appointment($service);

        $this->set($appointment, 'completed');
        $this->set($appointment, 'completed');

        $this->assertSame(2, StockMovement::query()->count());
    }

    public function test_leaving_completed_reverses_the_outbound_movements(): void
    {
        [$service, $a] = $this->serviceWithProducts();
        $appointment = $this->appointment($service);
        $this->set($appointment, 'completed');

        $this->set($appointment, 'cancelled');

        $this->assertSame('cancelled', $appointment->fresh()->status);
        $outbound = StockMovement::query()->where('type', 'outbound')->get();
        $this->assertCount(2, $outbound);
        foreach ($outbound as $original) {
            $reversal = StockMovement::query()->where('reverses_movement_id', $original->id)->sole();
            $this->assertSame('reversal', $reversal->type);
            $this->assertSame($original->product_id, $reversal->product_id);
            $this->assertSame(-$original->quantity, $reversal->quantity);
            $this->assertSame(-$original->total_cost, $reversal->total_cost);
        }
        $this->assertSame(0, (int) Product::query()->withStock()->find($a->id)->stock);
    }

    public function test_completing_again_after_leaving_uses_the_products_again_once(): void
    {
        [$service, $a] = $this->serviceWithProducts();
        $appointment = $this->appointment($service);

        $this->set($appointment, 'completed');
        $this->set($appointment, 'confirmed');
        $this->set($appointment, 'completed');

        $this->assertSame(4 + 2, StockMovement::query()->count());
        $this->assertSame(-30_000, (int) Product::query()->withStock()->find($a->id)->stock);
    }

    public function test_completing_copies_the_colour_formula_to_the_client(): void
    {
        [$service] = $this->serviceWithProducts(colour: true);
        $client = Client::factory()->create();
        $appointment = $this->appointment($service, ['client_id' => $client->id, 'colour_formula' => '6.1 + 7.3']);

        $this->set($appointment, 'completed');

        $this->assertSame('6.1 + 7.3', $client->fresh()->colour_formula);
    }

    public function test_completing_an_older_visit_keeps_the_formula_of_a_newer_one(): void
    {
        $service = Service::factory()->create(['uses_colour_formula' => true]);
        $client = Client::factory()->create();
        $newer = $this->appointment($service, ['client_id' => $client->id, 'colour_formula' => 'newer', 'starts_at' => '2026-11-20 10:00:00', 'ends_at' => '2026-11-20 11:00:00']);
        $older = $this->appointment($service, ['client_id' => $client->id, 'colour_formula' => 'older', 'starts_at' => '2026-11-10 10:00:00', 'ends_at' => '2026-11-10 11:00:00']);

        $this->set($newer, 'completed');
        $this->set($older, 'completed');

        $this->assertSame('newer', $client->fresh()->colour_formula);
    }

    public function test_completing_leaves_the_client_formula_when_the_service_does_not_use_one(): void
    {
        [$service] = $this->serviceWithProducts(colour: false);
        $client = Client::factory()->create();
        $client->forceFill(['colour_formula' => 'old'])->save();
        $appointment = $this->appointment($service, ['client_id' => $client->id, 'colour_formula' => 'stray']);

        $this->set($appointment, 'completed');

        $this->assertSame('old', $client->fresh()->colour_formula);
    }

    public function test_completing_without_a_formula_leaves_the_client_formula(): void
    {
        [$service] = $this->serviceWithProducts(colour: true);
        $client = Client::factory()->create();
        $client->forceFill(['colour_formula' => 'old'])->save();
        $appointment = $this->appointment($service, ['client_id' => $client->id, 'colour_formula' => null]);

        $this->set($appointment, 'completed');

        $this->assertSame('old', $client->fresh()->colour_formula);
    }

    public function test_leaving_completed_restores_the_formula_from_the_latest_remaining_completed_appointment(): void
    {
        $service = Service::factory()->create(['uses_colour_formula' => true]);
        $plain = Service::factory()->create(['uses_colour_formula' => false]);
        $client = Client::factory()->create();
        $make = fn (Service $s, string $day, ?string $formula) => $this->appointment($s, [
            'client_id' => $client->id,
            'colour_formula' => $formula,
            'starts_at' => '2026-11-'.$day.' 10:00:00',
            'ends_at' => '2026-11-'.$day.' 11:00:00',
        ]);
        $first = $make($service, '10', 'first');
        $second = $make($service, '12', 'second');
        $third = $make($service, '14', 'third');
        $noFormula = $make($service, '16', null);
        $notColour = $make($plain, '18', 'ignored');

        foreach ([$first, $second, $third, $noFormula, $notColour] as $appointment) {
            $this->set($appointment, 'completed');
        }
        $this->assertSame('third', $client->fresh()->colour_formula);

        $this->set($third, 'cancelled');
        $this->assertSame('second', $client->fresh()->colour_formula);

        $this->set($second, 'no_show');
        $this->assertSame('first', $client->fresh()->colour_formula);

        $this->set($first, 'pending');
        $this->assertNull($client->fresh()->colour_formula);
    }

    public function test_leaving_completed_keeps_the_client_formula_when_this_visit_did_not_set_one(): void
    {
        $uses = Service::factory()->create(['uses_colour_formula' => true]);
        $plain = Service::factory()->create(['uses_colour_formula' => false]);
        $client = Client::factory()->create();
        $client->forceFill(['colour_formula' => 'from elsewhere'])->save();

        $noFormula = $this->appointment($uses, ['client_id' => $client->id, 'colour_formula' => null]);
        $notColour = $this->appointment($plain, ['client_id' => $client->id, 'colour_formula' => 'stray']);

        foreach ([$noFormula, $notColour] as $appointment) {
            $this->set($appointment, 'completed');
            $this->set($appointment, 'pending');
            $this->assertSame('from elsewhere', $client->fresh()->colour_formula);
        }
    }
}
