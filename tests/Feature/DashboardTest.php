<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Obligation;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_header_has_the_date_the_greeting_and_the_first_name(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Ana Maria Silva']));

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('date_label', 'SEGUNDA-FEIRA, 23 DE NOVEMBRO DE 2026')
            ->where('greeting', 'Boa tarde')
            ->where('first_name', 'Ana')
        );
    }

    #[DataProvider('greetings')]
    public function test_the_greeting_follows_the_time_of_day_in_lisbon(string $time, string $greeting): void
    {
        $this->travelTo("2026-11-23 {$time}");
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('greeting', $greeting));
    }

    /** @return array<string, array{string, string}> */
    public static function greetings(): array
    {
        return [
            'before five' => ['04:59:00', 'Boa noite'],
            'five' => ['05:00:00', 'Bom dia'],
            'before noon' => ['11:59:00', 'Bom dia'],
            'noon' => ['12:00:00', 'Boa tarde'],
            'before eight' => ['19:59:00', 'Boa tarde'],
            'eight' => ['20:00:00', 'Boa noite'],
        ];
    }

    public function test_revenue_changes_against_yesterday_and_the_same_days_of_last_month(): void
    {
        $this->actingAs($me = User::factory()->create());

        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 30_000, 'starts_at' => '2026-11-23 09:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 20_000, 'starts_at' => '2026-11-22 09:00:00']);
        // Last month, days 1 to 23 count; the 24th does not.
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 40_000, 'starts_at' => '2026-10-23 09:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 99_000, 'starts_at' => '2026-10-24 09:00:00']);

        // 50 € this month so far (22 and 23 November) against 40 € last month.
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('revenue.today_change', 50)
            ->where('revenue.month_change', 25)
        );
    }

    public function test_a_revenue_change_is_null_when_the_previous_period_is_zero(): void
    {
        $this->actingAs($me = User::factory()->create());

        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 30_000, 'starts_at' => '2026-11-23 09:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('revenue.today_change', null)
            ->where('revenue.month_change', null)
            ->where('finance.change', null)
        );
    }

    public function test_the_week_chart_has_revenue_and_confirmed_expenses_per_day(): void
    {
        $this->actingAs($me = User::factory()->create());

        // Monday 23 November 2026 is the first day of the week.
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 30_000, 'starts_at' => '2026-11-23 09:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 10_000, 'starts_at' => '2026-11-25 09:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'confirmed', 'price' => 99_000, 'starts_at' => '2026-11-25 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 20_000, 'starts_at' => '2026-11-22 09:00:00']);

        $this->purchase('2026-11-23', 5_000, confirmed: true);
        $this->purchase('2026-11-23', 2_000, confirmed: true);
        $this->purchase('2026-11-23', 77_000, confirmed: false);
        $this->purchase('2026-11-22', 66_000, confirmed: true);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('finance.days', 7)
            ->where('finance.days.0.label', 'Seg')
            ->where('finance.days.0.revenue', 30_000)
            ->where('finance.days.0.expenses', 7_000)
            ->where('finance.days.2.revenue', 10_000)
            ->where('finance.days.2.expenses', 0)
            ->where('finance.days.6.label', 'Dom')
            ->where('finance.month_revenue', "50,00\u{00A0}€") // so far: the 25th has not happened yet
        );
    }

    public function test_the_week_chart_expenses_include_paid_expenses_on_their_date_and_leave_out_pending_ones(): void
    {
        $this->actingAs(User::factory()->create());

        $this->purchase('2026-11-23', 5_000, confirmed: true);
        Expense::factory()->create(['date' => '2026-11-23', 'amount' => 3_000, 'status' => 'paid']);
        Expense::factory()->create(['date' => '2026-11-23', 'amount' => 90_000, 'status' => 'pending']);
        Expense::factory()->create(['date' => '2026-11-24', 'amount' => 4_000, 'status' => 'paid']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('finance.days.0.expenses', 8_000)
            ->where('finance.days.1.expenses', 4_000)
            ->where('finance.days.2.expenses', 0)
        );
    }

    public function test_upcoming_obligations_lists_overdue_and_soon_due_todo_obligations_with_tones(): void
    {
        $this->actingAs(User::factory()->create());

        $soon = Obligation::factory()->iva()->create(['description' => 'Soon', 'due_date' => '2026-12-10', 'amount' => 50_000]);
        $overdue = Obligation::factory()->irs()->withoutAmount()->create(['description' => 'Late', 'due_date' => '2026-11-20']);
        Obligation::factory()->done()->create(['due_date' => '2026-11-25']);
        Obligation::factory()->create(['due_date' => '2026-12-24']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('obligations', 2)
            ->where('obligations.0.id', $overdue->id)
            ->where('obligations.0.type', 'IRS')
            ->where('obligations.0.amount', 'a confirmar')
            ->where('obligations.0.tone', 'danger')
            ->where('obligations.1.id', $soon->id)
            ->where('obligations.1.tone', 'warning')
        );
    }

    public function test_upcoming_obligations_is_empty_without_obligations_to_handle(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('obligations', 0));
    }

    public function test_the_week_change_compares_with_the_same_days_of_last_week(): void
    {
        $this->actingAs($me = User::factory()->create());

        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 30_000, 'starts_at' => '2026-11-23 09:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'completed', 'price' => 20_000, 'starts_at' => '2026-11-16 09:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('finance.change', 50));
    }

    public function test_the_visit_margin_is_price_minus_labour_minus_stock_used(): void
    {
        $this->actingAs($me = User::factory()->create());
        $product = Product::factory()->create();

        // 30 € - 1 h at 10 € = 20 €, with no stock used.
        Appointment::factory()->for($me)->create(['status' => 'completed', 'starts_at' => '2026-11-02 09:00:00']);
        // 100 € - 30 min at 20 € = 90 €, less 4 € of stock: 86 €.
        $visit = Appointment::factory()->for($me)->create([
            'status' => 'completed', 'price' => 100_000, 'duration_minutes' => 30, 'hourly_rate' => 20_000, 'starts_at' => '2026-11-03 09:00:00',
        ]);
        $this->movement($product, -10_000, ['type' => 'outbound', 'total_cost' => -4_000, 'appointment_id' => $visit->id]);
        // Not counted: not completed.
        Appointment::factory()->for($me)->create(['status' => 'confirmed', 'starts_at' => '2026-11-04 09:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('margin.amount', "106,00\u{00A0}€")
            ->where('margin.percent', 82) // 106 of 130
        );
    }

    public function test_the_visit_margin_ignores_stock_that_was_reversed_when_the_visit_was_reopened(): void
    {
        $this->actingAs($me = User::factory()->create());
        $product = Product::factory()->create();
        $visit = Appointment::factory()->for($me)->create([
            'status' => 'completed', 'price' => 100_000, 'duration_minutes' => 60, 'hourly_rate' => 10_000, 'starts_at' => '2026-11-03 09:00:00',
        ]);

        // Completed, reopened and completed again: two outbounds, the first one reversed.
        $first = $this->movement($product, -10_000, ['type' => 'outbound', 'total_cost' => -4_000, 'appointment_id' => $visit->id]);
        $this->movement($product, 10_000, ['type' => 'reversal', 'total_cost' => 4_000, 'reverses_movement_id' => $first->id]);
        $this->movement($product, -10_000, ['type' => 'outbound', 'total_cost' => -5_000, 'appointment_id' => $visit->id]);

        // 100 € - 10 € of labour - 5 € of stock.
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('margin.amount', "85,00\u{00A0}€")
            ->where('margin.percent', 85)
        );
    }

    public function test_the_margin_percentage_is_null_without_revenue(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('margin.amount', "0,00\u{00A0}€")
            ->where('margin.percent', null)
        );
    }

    public function test_marcacoes_hoje_counts_my_appointments_without_cancelled_ones_next_to_the_shared_pending_count(): void
    {
        $this->actingAs($me = User::factory()->create());
        $other = User::factory()->create();

        Appointment::factory()->for($me)->create(['status' => 'pending', 'starts_at' => '2026-11-23 09:00:00', 'ends_at' => '2026-11-23 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'confirmed', 'starts_at' => '2026-11-23 11:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'cancelled', 'starts_at' => '2026-11-23 13:00:00']);
        Appointment::factory()->for($other)->create(['status' => 'confirmed', 'starts_at' => '2026-11-23 14:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('today', 2)
            ->where('pendingCount', 1)
        );
    }

    /** @return array<string, array{0: list<array{0: string, 1: string}>, 1: int}> */
    public static function unconfirmedToday(): array
    {
        return [
            'one pending, one confirmed' => [[['pending', '09:00'], ['confirmed', '11:00']], 1],
            'two pending' => [[['pending', '09:00'], ['pending', '11:00']], 2],
            'only confirmed or completed' => [[['confirmed', '09:00'], ['completed', '11:00']], 0],
            'no appointments' => [[], 0],
            'cancelled or no-show' => [[['cancelled', '09:00'], ['no_show', '11:00']], 0],
        ];
    }

    /** @param list<array{0: string, 1: string}> $appointments */
    #[DataProvider('unconfirmedToday')]
    public function test_today_pending_counts_my_pending_appointments_of_today(array $appointments, int $expected): void
    {
        $this->actingAs($me = User::factory()->create());

        foreach ($appointments as [$status, $time]) {
            Appointment::factory()->for($me)->create(['status' => $status, 'starts_at' => "2026-11-23 {$time}:00", 'ends_at' => "2026-11-23 {$time}:00"]);
        }

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('today_pending', $expected)
            ->where('pendingCount', $expected)
            ->has('today', count(array_filter($appointments, fn (array $a) => ! in_array($a[0], ['cancelled', 'no_show'], true))))
        );
    }

    public function test_today_pending_leaves_out_other_days_and_other_staff_members(): void
    {
        $this->actingAs($me = User::factory()->create());
        $other = User::factory()->create();

        Appointment::factory()->for($me)->create(['status' => 'pending', 'starts_at' => '2026-11-24 09:00:00', 'ends_at' => '2026-11-24 10:00:00']);
        Appointment::factory()->for($me)->create(['status' => 'pending', 'starts_at' => '2026-11-22 09:00:00', 'ends_at' => '2026-11-22 10:00:00']);
        Appointment::factory()->for($other)->create(['status' => 'pending', 'starts_at' => '2026-11-23 09:00:00', 'ends_at' => '2026-11-23 10:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('today_pending', 0)
            ->has('today', 0)
            ->where('pendingCount', 2)
        );
    }

    public function test_salon_wide_figures_include_other_staff_members_visits(): void
    {
        $this->actingAs(User::factory()->create());
        $other = User::factory()->create();

        Appointment::factory()->for($other)->create(['status' => 'completed', 'price' => 30_000, 'duration_minutes' => 60, 'hourly_rate' => 10_000, 'starts_at' => '2026-11-23 09:00:00']);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('revenue.today', "30,00\u{00A0}€")
            ->where('margin.amount', "20,00\u{00A0}€")
            ->where('finance.days.0.revenue', 30_000)
            ->has('today', 0)
        );
    }

    public function test_appointments_page_opens_booking_when_the_url_asks_for_a_new_appointment(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/appointments?new=1')->assertInertia(fn (Assert $page) => $page->where('book_new', true));
        $this->get('/appointments')->assertInertia(fn (Assert $page) => $page->where('book_new', false));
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

    private function purchase(string $date, int $total, bool $confirmed): void
    {
        $purchase = Purchase::factory()->create(['purchase_date' => $date]);
        $purchase->forceFill(['status' => $confirmed ? PurchaseStatus::Confirmed->value : PurchaseStatus::UnderReview->value])->save();
        $purchase->lines()->create(['product_id' => Product::factory()->create()->id, 'units_received' => 1_000, 'total_paid' => $total]);
    }
}
