<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.name', $user->name)
            );
    }

    public function test_the_dashboard_is_served_in_european_portuguese()
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('<html lang="pt-PT">', escape: false);
    }

    public function test_today_lists_only_my_appointments_of_today_without_cancelled_or_no_show(): void
    {
        $this->actingAs($me = User::factory()->create());
        $other = User::factory()->create();

        $mine = Appointment::factory()->for($me)->create(['status' => 'confirmed', 'starts_at' => '2026-11-23 09:00:00', 'ends_at' => '2026-11-23 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'cancelled', 'starts_at' => '2026-11-23 11:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'no_show', 'starts_at' => '2026-11-23 11:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'confirmed', 'starts_at' => '2026-11-24 09:00:00', 'ends_at' => '2026-11-24 10:00:00']);
        Appointment::factory()->for($other)->create(['status' => 'confirmed', 'starts_at' => '2026-11-23 09:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('today', 1)
            ->where('today.0.id', $mine->id)
            ->where('today.0.time', '09:00')
        );
    }

    public function test_pending_lists_only_my_pending_appointments(): void
    {
        $this->actingAs($me = User::factory()->create());
        $other = User::factory()->create();

        $mine = Appointment::factory()->for($me)->create(['status' => 'pending', 'starts_at' => '2026-11-25 09:00:00', 'ends_at' => '2026-11-25 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'confirmed']);
        Appointment::factory()->for($other)->create(['status' => 'pending']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('pending', 1)
            ->where('pending.0.id', $mine->id)
            ->where('pending.0.date', '25/11/2026')
        );
    }

    public function test_revenue_is_salon_wide_and_counts_completed_appointments_whether_paid_or_not(): void
    {
        $this->actingAs($me = User::factory()->create());
        $other = User::factory()->create();

        // Today: mine (paid in full) and another Staff member's (unpaid).
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 30_000, 'starts_at' => '2026-11-23 09:00:00']);
        Appointment::factory()->for($other)->create(['status' => 'completed', 'price' => 20_000, 'starts_at' => '2026-11-23 10:00:00']);
        // Earlier this month.
        Appointment::factory()->for($other)->create(['status' => 'completed', 'price' => 10_000, 'starts_at' => '2026-11-02 10:00:00']);
        // Not counted: other statuses and other months.
        Appointment::factory()->for($me)->create(['status' => 'confirmed', 'price' => 99_000, 'starts_at' => '2026-11-23 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'cancelled', 'price' => 99_000, 'starts_at' => '2026-11-23 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 99_000, 'starts_at' => '2026-10-31 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 99_000, 'starts_at' => '2026-12-01 10:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('revenue.today', "50,00\u{00A0}€")
            ->where('revenue.month', "60,00\u{00A0}€")
        );
    }

    public function test_low_stock_lists_products_below_their_minimum_quantity(): void
    {
        $this->actingAs(User::factory()->create());

        $low = Product::factory()->create(['name' => 'Champô', 'minimum_quantity' => 500_000]);
        $this->movement($low, 200_000);
        $enough = Product::factory()->create(['minimum_quantity' => 500_000]);
        $this->movement($enough, 500_000);
        Product::factory()->create(['minimum_quantity' => 0]);
        Product::factory()->create(['minimum_quantity' => 100_000])->delete();

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('low_stock', 1)
            ->where('low_stock.0.id', $low->id)
            ->where('low_stock.0.name', 'Champô')
        );
    }

    private function movement(Product $product, int $quantity): void
    {
        StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity' => $quantity,
            'created_by' => User::factory()->create()->id,
            'occurred_at' => now(),
        ]);
    }
}
