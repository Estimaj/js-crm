<?php

namespace Tests\Feature\Reports;

use App\Enums\PurchaseStatus;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private const EUR = "\u{00A0}€";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
    }

    private function revenue(int $price, string $startsAt = '2026-11-10 10:00:00'): void
    {
        Appointment::factory()->create(['status' => 'completed', 'price' => $price, 'starts_at' => $startsAt, 'ends_at' => $startsAt]);
    }

    private function purchase(int $total, string $date): void
    {
        $purchase = Purchase::factory()->create(['purchase_date' => $date]);
        $purchase->forceFill(['status' => PurchaseStatus::Confirmed->value])->save();
        $purchase->lines()->create(['product_id' => Product::factory()->create()->id, 'units_received' => 1_000, 'total_paid' => $total]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_the_old_portuguese_address_no_longer_exists(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/relatorios')->assertNotFound();
    }

    public function test_reports_defaults_to_the_current_month_and_marks_it_partial(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports')
                ->where('range', ['from' => '2026-11-01', 'to' => '2026-11-30'])
                ->where('partial', true)
            );
    }

    public function test_a_finished_range_is_not_partial_and_validates_like_finance(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/reports?start=2026-10-01&end=2026-10-31')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('range', ['from' => '2026-10-01', 'to' => '2026-10-31'])
            ->where('partial', false));
        $this->get('/reports?start=2026-10-31&end=2026-10-01')->assertSessionHasErrors('end');
        $this->get('/reports?start=2026-10-01')->assertSessionHasErrors('end');
    }

    public function test_the_balance_has_groups_with_sub_rows_the_purchases_line_and_profit(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(100_000);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-01']);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 10_000, 'date' => '2026-11-02']);
        Expense::factory()->paid()->variable()->create(['description' => 'Limpeza', 'amount' => 5_000, 'date' => '2026-11-03']);
        Expense::factory()->paid()->other()->create(['description' => 'Segurança Social', 'amount' => 10_000, 'date' => '2026-11-04']);
        Expense::factory()->pending()->fixed()->create(['description' => 'Luz', 'amount' => 99_000, 'date' => '2026-11-05']);
        $this->purchase(15_000, '2026-11-06');

        $eur = self::EUR;

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.0', ['key' => 'revenue', 'description' => 'Faturação', 'amount' => "100,00{$eur}", 'percent' => 100, 'rows' => []])
                ->where('sections.1.description', 'Despesas fixas')
                ->where('sections.1.amount', "40,00{$eur}")
                ->where('sections.1.percent', 40)
                ->where('sections.1.rows', [['description' => 'Renda', 'amount' => "40,00{$eur}", 'percent' => 40]])
                ->where('sections.2.description', 'Despesas variáveis')
                ->where('sections.2.amount', "20,00{$eur}")
                ->where('sections.2.rows.0.description', 'Limpeza')
                ->where('sections.2.rows.1', ['description' => 'Compras de produtos', 'amount' => "15,00{$eur}", 'percent' => 15])
                ->where('sections.3.description', 'Outras despesas')
                ->where('sections.3.rows.0.description', 'Segurança Social')
                ->where('sections.4', ['key' => 'profit', 'description' => 'Lucro', 'amount' => "30,00{$eur}", 'percent' => 30, 'rows' => []])
                ->where('cards.revenue.amount', "100,00{$eur}")
                ->where('cards.expenses.amount', "70,00{$eur}")
                ->where('cards.expenses.percent', 70)
                ->where('cards.profit.amount', "30,00{$eur}")
                ->where('cards.profit.percent', 30)
            );
    }

    public function test_percentages_are_null_when_revenue_is_zero(): void
    {
        $this->actingAs(User::factory()->create());

        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 30_000, 'date' => '2026-11-01']);
        $this->purchase(10_000, '2026-11-02');

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.2.percent', null)
                ->where('sections.2.rows.0.percent', null)
                ->where('sections.3.percent', null)
                ->where('sections.0.percent', null)
                ->where('sections.1.percent', null)
                ->where('sections.1.rows.0.percent', null)
                ->where('sections.4.percent', null)
                ->where('cards.expenses.percent', null)
                ->where('cards.profit.percent', null)
            );
    }

    public function test_percentages_are_rounded_half_up_to_one_decimal_and_can_fall_outside_0_to_100(): void
    {
        // Whole percentages reach the page as JSON integers, so the assertions read 150, not 150.0.
        $this->actingAs(User::factory()->create());

        $this->revenue(30_000);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 20_000, 'date' => '2026-11-01']);
        Expense::factory()->paid()->other()->create(['description' => 'Formação', 'amount' => 25_000, 'date' => '2026-11-02']);

        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.1.percent', 66.7)
                ->where('sections.3.percent', 83.3)
                ->where('cards.expenses.percent', 150)
                ->where('cards.profit.percent', -50)
                ->where('sections.4.percent', -50)
            );
    }

    public function test_a_small_negative_percentage_rounds_to_zero_without_a_sign(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(1_000_000);
        Expense::factory()->paid()->fixed()->create(['description' => 'Renda', 'amount' => 1_000_100, 'date' => '2026-11-01']);

        $page = $this->get('/reports')->assertOk()->viewData('page');

        // -0.0 would reach the page as -0 and print as "-0,0%".
        $this->assertSame('0', json_encode($page['props']['cards']['profit']['percent']));
    }

    private function visit(ServiceCategory $category, int $price, string $startsAt = '2026-11-10 10:00:00', string $status = 'completed'): Appointment
    {
        $service = Service::factory()->create(['service_category_id' => $category->id]);

        return Appointment::factory()->create([
            'service_id' => $service->id, 'service_category_id' => $category->id, 'status' => $status, 'price' => $price,
            'starts_at' => $startsAt, 'ends_at' => $startsAt, 'duration_minutes' => 60, 'hourly_rate' => 10_000,
        ]);
    }

    public function test_the_services_section_totals_completed_visits_per_category_and_adds_up_to_revenue(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);

        $this->visit($hair, 60_000);
        $this->visit($hair, 20_000);
        $this->visit($nails, 20_000);
        $this->visit($nails, 99_000, status: 'pending');
        $this->visit($nails, 99_000, startsAt: '2026-10-10 10:00:00');

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cards.revenue.amount', '100,00'.self::EUR)
            ->has('services', 2)
            ->where('services.0.name', 'Cabelo')->where('services.0.revenue', '80,00'.self::EUR)->where('services.0.percent', 80)->where('services.0.cost', '20,00'.self::EUR)->where('services.0.margin', '60,00'.self::EUR)
            ->where('services.1.name', 'Unhas')->where('services.1.revenue', '20,00'.self::EUR)->where('services.1.percent', 20)->where('services.1.cost', '10,00'.self::EUR)->where('services.1.margin', '10,00'.self::EUR)
        );
    }

    public function test_the_services_section_shows_dashes_for_zero_amounts_and_zero_revenue(): void
    {
        $this->actingAs(User::factory()->create());
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $this->visit($category, 0);

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('services.0.revenue', '—')->where('services.0.percent', null)->where('services.0.cost', '10,00'.self::EUR)->where('services.0.margin', '-10,00'.self::EUR));
    }

    public function test_the_visit_margin_is_worked_from_the_rounded_visit_cost_so_cost_and_margin_add_up_to_revenue(): void
    {
        $this->actingAs(User::factory()->create());
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $visit = $this->visit($category, 100_000);
        // 60 min at 15,145 €/h costs exactly 15,145 €.
        $visit->update(['hourly_rate' => 15_145]);

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->where('services.0.revenue', '100,00'.self::EUR)
            ->where('services.0.cost', '15,15'.self::EUR)
            ->where('services.0.margin', '84,85'.self::EUR));
    }

    public function test_a_category_with_zero_revenue_has_no_percent_even_when_the_total_is_not_zero(): void
    {
        $this->actingAs(User::factory()->create());
        $this->visit(ServiceCategory::factory()->create(['name' => 'Cabelo']), 30_000);
        $this->visit(ServiceCategory::factory()->create(['name' => 'Brinde']), 0);

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->where('services.0.percent', null)
            ->where('services.0.name', 'Brinde')
            ->where('services.1.percent', 100));
    }

    public function test_an_archived_category_with_visits_in_the_period_is_shown(): void
    {
        $this->actingAs(User::factory()->create());
        $old = ServiceCategory::factory()->create(['name' => 'Antiga']);
        $this->visit($old, 30_000);
        $old->delete();

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)->where('services.0.name', 'Antiga'));
        $this->get('/reports?start=2026-10-01&end=2026-10-31')->assertInertia(fn (Assert $page) => $page->has('services', 0));
    }

    public function test_visits_are_grouped_by_the_category_the_appointment_holds(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        $visit = $this->visit($hair, 30_000);
        $visit->service->update(['service_category_id' => $nails->id]);

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)->where('services.0.name', 'Cabelo'));
    }

    private function visitOf(Service $service, int $price, string $startsAt = '2026-11-10 10:00:00'): Appointment
    {
        return Appointment::factory()->create([
            'service_id' => $service->id, 'service_category_id' => $service->service_category_id, 'status' => 'completed', 'price' => $price,
            'starts_at' => $startsAt, 'ends_at' => $startsAt, 'duration_minutes' => 60, 'hourly_rate' => 10_000,
        ]);
    }

    public function test_service_rows_sit_under_their_category_with_the_four_figures_and_add_up_to_it(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $cut = Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        $colour = Service::factory()->create(['name' => 'Cor', 'service_category_id' => $hair->id]);
        $this->visitOf($cut, 60_000);
        $this->visitOf($cut, 20_000);
        $this->visitOf($colour, 20_000);

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)
            ->where('services.0.revenue', '100,00'.self::EUR)
            ->where('services.0.cost', '30,00'.self::EUR)
            ->where('services.0.margin', '70,00'.self::EUR)
            ->has('services.0.services', 2)
            ->where('services.0.services.0', ['name' => 'Cor', 'revenue' => '20,00'.self::EUR, 'percent' => 20, 'cost' => '10,00'.self::EUR, 'margin' => '10,00'.self::EUR])
            ->where('services.0.services.1', ['name' => 'Corte', 'revenue' => '80,00'.self::EUR, 'percent' => 80, 'cost' => '20,00'.self::EUR, 'margin' => '60,00'.self::EUR])
        );
    }

    public function test_an_active_service_with_no_visits_is_listed_with_dashes(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $cut = Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        Service::factory()->create(['name' => 'Alisamento', 'service_category_id' => $hair->id]);
        $this->visitOf($cut, 30_000);

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->has('services.0.services', 2)
            ->where('services.0.services.0', ['name' => 'Alisamento', 'revenue' => '—', 'percent' => null, 'cost' => '—', 'margin' => '—']));
    }

    public function test_an_archived_service_is_hidden_without_a_figure_and_listed_with_one(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $cut = Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        $old = Service::factory()->create(['name' => 'Antigo', 'service_category_id' => $hair->id]);
        Service::factory()->create(['name' => 'Velho', 'service_category_id' => $hair->id])->delete();
        $this->visitOf($cut, 30_000);
        $this->visitOf($old, 10_000);
        $old->delete();

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->has('services.0.services', 2)
            ->where('services.0.services.0.name', 'Antigo')
            ->where('services.0.services.1.name', 'Corte'));
        $this->get('/reports?start=2026-10-01&end=2026-10-31')->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)
            ->has('services.0.services', 1)
            ->where('services.0.services.0.name', 'Corte'));
    }

    public function test_an_active_service_is_listed_with_dashes_when_its_category_has_no_visits(): void
    {
        $this->actingAs(User::factory()->create());
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        Service::factory()->create(['name' => 'Manicure', 'service_category_id' => $nails->id]);

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)
            ->where('services.0', [
                'name' => 'Unhas', 'revenue' => '—', 'percent' => null, 'cost' => '—', 'margin' => '—',
                'services' => [['name' => 'Manicure', 'revenue' => '—', 'percent' => null, 'cost' => '—', 'margin' => '—']],
            ]));
    }

    public function test_a_service_moved_to_another_category_is_not_listed_twice(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $nails = ServiceCategory::factory()->create(['name' => 'Unhas']);
        $moved = Service::factory()->create(['name' => 'Corte', 'service_category_id' => $hair->id]);
        $other = Service::factory()->create(['name' => 'Gel', 'service_category_id' => $nails->id]);
        $this->visitOf($moved, 30_000);
        $this->visitOf($other, 10_000);
        $moved->update(['service_category_id' => $nails->id]);

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->has('services.0.services', 1)->where('services.0.services.0.name', 'Corte')
            ->has('services.1.services', 1)->where('services.1.services.0.name', 'Gel'));
    }

    public function test_service_rows_add_up_to_the_category_when_costs_round(): void
    {
        $this->actingAs(User::factory()->create());
        $hair = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        foreach (['A', 'B'] as $name) {
            $service = Service::factory()->create(['name' => $name, 'service_category_id' => $hair->id]);
            // 60 min at 15,145 €/h costs exactly 15,145 €, shown as 15,15 €.
            $this->visitOf($service, 50_000)->update(['hourly_rate' => 15_145]);
        }

        $this->get('/reports')->assertInertia(fn (Assert $page) => $page
            ->where('services.0.services.0.cost', '15,15'.self::EUR)
            ->where('services.0.services.1.cost', '15,15'.self::EUR)
            ->where('services.0.cost', '30,30'.self::EUR)
            ->where('services.0.margin', '69,70'.self::EUR));
    }

    public function test_the_vat_group_has_its_lines_and_total_and_flags_a_payable_difference(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(123_000);
        Expense::factory()->paid()->fixed()->create(['amount' => 61_500, 'vat_rate' => 23, 'date' => '2026-11-02']);
        Expense::factory()->paid()->fixed()->create(['amount' => 10_000, 'vat_rate' => 0, 'date' => '2026-11-03']);

        $eur = self::EUR;

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('vat', ['sales' => "23,00{$eur}", 'costs' => "11,50{$eur}", 'difference' => "11,50{$eur}", 'payable' => true])
            ->where('sections.4.description', 'Lucro')
            ->where('sections.4.amount', "51,50{$eur}"));
    }

    public function test_a_negative_vat_difference_is_not_flagged_and_profit_is_unchanged(): void
    {
        $this->actingAs(User::factory()->create());

        $this->revenue(123_000);
        Expense::factory()->paid()->fixed()->create(['amount' => 246_000, 'vat_rate' => 23, 'date' => '2026-11-02']);

        $eur = self::EUR;

        $this->get('/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('vat.payable', false)
            ->where('vat.difference', "-23,00{$eur}")
            ->where('sections.4.amount', "-123,00{$eur}"));
    }
}
