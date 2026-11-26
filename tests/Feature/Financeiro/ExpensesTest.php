<?php

namespace Tests\Feature\Financeiro;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpensesTest extends TestCase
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
            'amount' => '1.250,50',
            'date' => '2026-11-05',
            'vat_rate' => 23,
            'kind' => 'fixed',
            'status' => 'paid',
        ], $overrides);
    }

    public function test_guests_cannot_record_an_expense(): void
    {
        auth()->logout();

        $this->post('/financeiro/despesas', $this->input())->assertRedirect('/login');
        $this->assertSame(0, Expense::count());
    }

    public function test_a_paid_expense_is_stored_in_thousandths_with_paid_at_set(): void
    {
        $this->post('/financeiro/despesas', $this->input(['amount' => '1250,5']))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('expenses', [
            'description' => 'Renda do espaço',
            'amount' => 1_250_500,
            'vat_rate' => 23,
            'kind' => 'fixed',
            'status' => 'paid',
            'paid_at' => '2026-11-23 12:00:00',
        ]);
        $this->assertSame('2026-11-05', Expense::first()->date->toDateString());
    }

    public function test_a_pending_expense_has_no_paid_at(): void
    {
        $this->post('/financeiro/despesas', $this->input(['amount' => '40', 'vat_rate' => 0, 'kind' => 'variable', 'status' => 'pending']))
            ->assertSessionHasNoErrors();

        $expense = Expense::firstOrFail();
        $this->assertSame(40_000, $expense->amount);
        $this->assertSame(0, $expense->vat_rate);
        $this->assertNull($expense->paid_at);
    }

    public function test_a_vat_rate_other_than_23_or_0_is_rejected(): void
    {
        $this->post('/financeiro/despesas', $this->input(['vat_rate' => 6]))->assertSessionHasErrors('vat_rate');
        $this->assertSame(0, Expense::count());
    }

    public function test_an_unknown_kind_or_status_is_rejected(): void
    {
        $this->post('/financeiro/despesas', $this->input(['kind' => 'luxury']))->assertSessionHasErrors('kind');
        $this->post('/financeiro/despesas', $this->input(['status' => 'late']))->assertSessionHasErrors('status');
    }

    public function test_a_missing_or_zero_amount_is_rejected(): void
    {
        $this->post('/financeiro/despesas', $this->input(['amount' => '']))->assertSessionHasErrors('amount');
        $this->post('/financeiro/despesas', $this->input(['amount' => '0']))->assertSessionHasErrors('amount');
        $this->assertSame(0, Expense::count());
    }

    public function test_description_and_date_are_required(): void
    {
        $this->post('/financeiro/despesas', $this->input(['description' => '', 'date' => '']))
            ->assertSessionHasErrors(['description', 'date']);
    }
}
