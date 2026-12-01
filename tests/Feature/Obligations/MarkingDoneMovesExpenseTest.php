<?php

namespace Tests\Feature\Obligations;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarkingDoneMovesExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
        $this->actingAs(User::factory()->create());
    }

    /** @return array{0: Obligation, 1: Expense} */
    private function linked(string $status = 'todo'): array
    {
        $paid = $status === 'done';
        $expense = Expense::factory()->create([
            'description' => 'IVA', 'amount' => 500_000, 'date' => '2026-12-10',
            'vat_rate' => 23, 'kind' => ExpenseKind::Fixed,
            'status' => $paid ? 'paid' : 'pending',
            'paid_at' => $paid ? '2026-11-11 09:00:00' : null,
        ]);
        $obligation = Obligation::factory()->create([
            'type' => 'iva', 'description' => 'IVA', 'due_date' => '2026-12-10',
            'amount' => 500_000, 'status' => $status, 'expense_id' => $expense->id,
        ]);

        return [$obligation, $expense];
    }

    /** @return array<string, string> */
    private function form(string $status): array
    {
        return [
            'type' => 'iva', 'description' => 'IVA', 'due_date' => '2026-12-10',
            'amount' => '500', 'status' => $status,
        ];
    }

    public function test_mark_done_marks_the_expense_paid_with_paid_at_and_keeps_the_due_date(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->post("/obligations/{$obligation->id}/done")->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('done', $obligation->refresh()->status->value);
        $this->assertSame(ExpenseStatus::Paid, $expense->status);
        $this->assertSame('2026-11-23 12:00:00', $expense->paid_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10', $expense->date->toDateString());
    }

    public function test_the_edit_form_gives_the_same_result_as_the_button(): void
    {
        [$viaButton, $buttonExpense] = $this->linked();
        [$viaForm, $formExpense] = $this->linked();

        $this->post("/obligations/{$viaButton->id}/done");
        $this->put("/obligations/{$viaForm->id}", $this->form('done'))->assertSessionHasNoErrors();

        $columns = ['description', 'amount', 'date', 'status', 'paid_at', 'vat_rate', 'kind'];
        $this->assertSame($viaButton->refresh()->status, $viaForm->refresh()->status);
        $this->assertEquals($buttonExpense->refresh()->only($columns), $formExpense->refresh()->only($columns));
    }

    public function test_setting_back_to_todo_makes_the_expense_pending_and_clears_paid_at(): void
    {
        [$obligation, $expense] = $this->linked('done');

        $this->put("/obligations/{$obligation->id}", $this->form('todo'))->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertNull($expense->paid_at);
        $this->assertSame('2026-12-10', $expense->date->toDateString());
    }

    public function test_mark_done_with_no_amount_and_no_expense_just_marks_it_done(): void
    {
        $obligation = Obligation::factory()->create(['amount' => null, 'expense_id' => null, 'status' => 'todo']);

        $this->post("/obligations/{$obligation->id}/done")->assertSessionHasNoErrors();

        $this->assertSame('done', $obligation->refresh()->status->value);
        $this->assertSame(0, Expense::query()->count());
    }

    public function test_mark_done_without_a_linked_expense_creates_none(): void
    {
        $obligation = Obligation::factory()->create(['amount' => 300_000, 'expense_id' => null, 'status' => 'todo']);

        $this->post("/obligations/{$obligation->id}/done")->assertSessionHasNoErrors();

        $this->assertSame(0, Expense::query()->count());
    }
}
