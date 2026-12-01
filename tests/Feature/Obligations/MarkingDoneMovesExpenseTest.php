<?php

namespace Tests\Feature\Obligations;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** @return array<string, mixed> */
    private function offer(array $overrides = []): array
    {
        return array_merge(['description' => 'Pagamento de IVA', 'amount' => '480,5', 'vat_rate' => 0, 'kind' => 'fixed'], $overrides);
    }

    private function unlinked(): Obligation
    {
        return Obligation::factory()->create([
            'amount' => 300_000, 'due_date' => '2026-12-10', 'expense_id' => null, 'status' => 'todo',
        ]);
    }

    public function test_skipping_the_offer_marks_done_and_creates_no_expense(): void
    {
        $obligation = $this->unlinked();

        $this->post("/obligations/{$obligation->id}/done")->assertSessionHasNoErrors();

        $this->assertSame('done', $obligation->refresh()->status->value);
        $this->assertNull($obligation->expense_id);
        $this->assertSame(0, Expense::query()->count());
    }

    public function test_accepting_the_offer_marks_done_and_creates_one_paid_linked_expense_on_the_due_date(): void
    {
        $obligation = $this->unlinked();

        $this->post("/obligations/{$obligation->id}/done", ['expense' => $this->offer()])->assertSessionHasNoErrors();

        $expense = Expense::query()->firstOrFail();
        $this->assertSame(1, Expense::query()->count());
        $this->assertSame('done', $obligation->refresh()->status->value);
        $this->assertSame($expense->id, $obligation->expense_id);
        $this->assertSame(ExpenseStatus::Paid, $expense->status);
        $this->assertNotNull($expense->paid_at);
        $this->assertSame('2026-12-10', $expense->date->toDateString());
        $this->assertSame('Pagamento de IVA', $expense->description);
        $this->assertSame(480_500, $expense->amount);
        $this->assertSame(0, $expense->vat_rate);
        $this->assertSame(ExpenseKind::Fixed, $expense->kind);
    }

    public function test_the_edit_form_accepting_the_offer_gives_the_same_result(): void
    {
        $obligation = $this->unlinked();

        $this->put("/obligations/{$obligation->id}", [
            'type' => 'iva', 'description' => 'IVA', 'due_date' => '2026-12-10', 'amount' => '300', 'status' => 'done',
            'expense' => $this->offer(),
        ])->assertSessionHasNoErrors();

        $expense = Expense::query()->firstOrFail();
        $this->assertSame($expense->id, $obligation->refresh()->expense_id);
        $this->assertSame(ExpenseStatus::Paid, $expense->status);
        $this->assertSame('2026-12-10', $expense->date->toDateString());
    }

    public function test_an_offer_on_an_obligation_with_no_amount_creates_nothing(): void
    {
        $obligation = Obligation::factory()->create(['amount' => null, 'expense_id' => null, 'status' => 'todo']);

        $this->post("/obligations/{$obligation->id}/done", ['expense' => $this->offer()])->assertSessionHasNoErrors();

        $this->assertSame('done', $obligation->refresh()->status->value);
        $this->assertSame(0, Expense::query()->count());
    }

    public function test_an_offer_on_an_already_linked_obligation_creates_no_second_expense(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->post("/obligations/{$obligation->id}/done", ['expense' => $this->offer()])->assertSessionHasNoErrors();

        $this->assertSame(1, Expense::query()->count());
        $this->assertSame($expense->id, $obligation->refresh()->expense_id);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badOffers(): array
    {
        return [
            'vat rate' => [['vat_rate' => 6]],
            'kind' => [['kind' => 'bogus']],
            'zero amount' => [['amount' => '0']],
            'missing amount' => [['amount' => '']],
            'missing description' => [['description' => '']],
        ];
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('badOffers')]
    public function test_an_offer_that_breaks_the_expense_rules_leaves_the_obligation_unchanged(array $overrides): void
    {
        $obligation = $this->unlinked();

        $this->post("/obligations/{$obligation->id}/done", ['expense' => $this->offer($overrides)])->assertSessionHasErrors();

        $this->assertSame('todo', $obligation->refresh()->status->value);
        $this->assertSame(0, Expense::query()->count());
    }
}
