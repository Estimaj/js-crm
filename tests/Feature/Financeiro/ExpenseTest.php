<?php

namespace Tests\Feature\Financeiro;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_factory_builds_a_pending_other_expense_with_casts(): void
    {
        $expense = Expense::factory()->create(['amount' => 12_500, 'date' => '2026-11-05'])->fresh();

        $this->assertSame(12_500, $expense->amount);
        $this->assertSame('2026-11-05', $expense->date->toDateString());
        $this->assertSame(23, $expense->vat_rate);
        $this->assertSame(ExpenseKind::Other, $expense->kind);
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertNull($expense->paid_at);
    }

    public function test_the_factory_states_set_the_kind_and_the_status(): void
    {
        $this->assertSame(ExpenseKind::Fixed, Expense::factory()->fixed()->create()->kind);
        $this->assertSame(ExpenseKind::Variable, Expense::factory()->variable()->create()->kind);
        $this->assertSame(ExpenseKind::Other, Expense::factory()->other()->create()->kind);

        $paid = Expense::factory()->paid()->create();
        $this->assertSame(ExpenseStatus::Paid, $paid->status);
        $this->assertNotNull($paid->paid_at);

        $pending = Expense::factory()->paid()->pending()->create();
        $this->assertSame(ExpenseStatus::Pending, $pending->status);
        $this->assertNull($pending->paid_at);
    }

    public function test_the_enums_have_portuguese_labels(): void
    {
        $this->assertSame(['Fixa', 'Variável', 'Outra'], array_map(fn (ExpenseKind $kind) => $kind->label(), ExpenseKind::cases()));
        $this->assertSame(['Paga', 'Pendente'], array_map(fn (ExpenseStatus $status) => $status->label(), ExpenseStatus::cases()));
    }

    public function test_expenses_are_hard_deleted(): void
    {
        $expense = Expense::factory()->create();

        $expense->delete();

        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    }
}
