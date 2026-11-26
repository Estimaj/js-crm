<?php

namespace Tests\Feature\Financeiro;

use App\Models\Expense;
use App\Models\User;
use App\Services\Business\BalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
        $this->actingAs(User::factory()->create());
    }

    /** @return array<string, mixed> */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'description' => 'Renda do espaço',
            'amount' => '1250,5',
            'date' => '2026-11-05',
            'vat_rate' => 23,
            'kind' => 'fixed',
            'status' => 'paid',
        ], $overrides);
    }

    private function monthExpenses(string $month): int
    {
        $start = CarbonImmutable::parse("$month-01", 'Europe/Lisbon');

        return (new BalanceService)->between($start, $start->endOfMonth())['expenses'];
    }

    public function test_guests_cannot_update_mark_paid_or_delete(): void
    {
        $expense = Expense::factory()->create();
        auth()->logout();

        $this->put("/financeiro/despesas/{$expense->id}", $this->input())->assertRedirect('/login');
        $this->post("/financeiro/despesas/{$expense->id}/pagar")->assertRedirect('/login');
        $this->delete("/financeiro/despesas/{$expense->id}")->assertRedirect('/login');
        $this->assertSame(1, Expense::count());
    }

    public function test_update_changes_every_field(): void
    {
        $expense = Expense::factory()->pending()->create();

        $this->put("/financeiro/despesas/{$expense->id}", $this->input([
            'description' => 'Eletricidade',
            'amount' => '80,5',
            'date' => '2026-10-02',
            'vat_rate' => 0,
            'kind' => 'variable',
            'status' => 'paid',
        ]))->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('Eletricidade', $expense->description);
        $this->assertSame(80_500, $expense->amount);
        $this->assertSame('2026-10-02', $expense->date->toDateString());
        $this->assertSame(0, $expense->vat_rate);
        $this->assertSame('variable', $expense->kind->value);
        $this->assertSame('paid', $expense->status->value);
    }

    public function test_update_validates_like_recording(): void
    {
        $expense = Expense::factory()->create();

        $this->put("/financeiro/despesas/{$expense->id}", $this->input(['amount' => '0', 'vat_rate' => 6]))
            ->assertSessionHasErrors(['amount', 'vat_rate']);
    }

    public function test_moving_the_date_into_another_month_moves_it_between_months(): void
    {
        $expense = Expense::factory()->paid()->create(['amount' => 100_000, 'date' => '2026-11-05']);
        $this->assertSame(100_000, $this->monthExpenses('2026-11'));
        $this->assertSame(0, $this->monthExpenses('2026-10'));

        $this->put("/financeiro/despesas/{$expense->id}", $this->input(['amount' => '100', 'date' => '2026-10-20']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $this->monthExpenses('2026-11'));
        $this->assertSame(100_000, $this->monthExpenses('2026-10'));
    }

    public function test_changing_status_to_paid_sets_paid_at_and_back_to_pending_clears_it(): void
    {
        $expense = Expense::factory()->pending()->create();

        $this->put("/financeiro/despesas/{$expense->id}", $this->input(['status' => 'paid']));
        $this->assertSame('2026-11-23 12:00:00', $expense->fresh()->paid_at->toDateTimeString());

        $this->put("/financeiro/despesas/{$expense->id}", $this->input(['status' => 'pending']));
        $this->assertNull($expense->fresh()->paid_at);
    }

    public function test_editing_an_already_paid_expense_keeps_its_paid_at(): void
    {
        $expense = Expense::factory()->paid()->create(['paid_at' => '2026-11-10 09:00:00']);

        $this->put("/financeiro/despesas/{$expense->id}", $this->input(['status' => 'paid', 'description' => 'Outra']));

        $this->assertSame('2026-11-10 09:00:00', $expense->fresh()->paid_at->toDateTimeString());
    }

    public function test_mark_paid_sets_paid_at_and_leaves_the_date(): void
    {
        $expense = Expense::factory()->pending()->create(['date' => '2026-11-05']);

        $this->post("/financeiro/despesas/{$expense->id}/pagar")->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('paid', $expense->status->value);
        $this->assertSame('2026-11-23 12:00:00', $expense->paid_at->toDateTimeString());
        $this->assertSame('2026-11-05', $expense->date->toDateString());
    }

    public function test_marking_a_paid_expense_paid_again_keeps_its_paid_at(): void
    {
        $expense = Expense::factory()->paid()->create(['paid_at' => '2026-11-10 09:00:00']);

        $this->post("/financeiro/despesas/{$expense->id}/pagar");

        $this->assertSame('2026-11-10 09:00:00', $expense->fresh()->paid_at->toDateTimeString());
    }

    public function test_an_october_expense_marked_paid_in_november_counts_in_october(): void
    {
        $expense = Expense::factory()->pending()->create(['amount' => 50_000, 'date' => '2026-10-15']);
        $this->assertSame(0, $this->monthExpenses('2026-10'));

        $this->post("/financeiro/despesas/{$expense->id}/pagar");

        $this->assertSame(50_000, $this->monthExpenses('2026-10'));
        $this->assertSame(0, $this->monthExpenses('2026-11'));
    }

    public function test_delete_removes_the_row(): void
    {
        $expense = Expense::factory()->create();

        $this->delete("/financeiro/despesas/{$expense->id}")->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    }
}
