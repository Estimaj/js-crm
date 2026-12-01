<?php

namespace Tests\Feature\Obligations;

use App\Models\Expense;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeletingLinkedExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
        $this->actingAs(User::factory()->create());
    }

    /** @return array<string, array{0: string}> */
    public static function statuses(): array
    {
        return ['pending' => ['pending'], 'paid' => ['paid']];
    }

    /** @return array{0: Obligation, 1: Expense} */
    private function linked(string $expenseStatus): array
    {
        $paid = $expenseStatus === 'paid';
        $expense = Expense::factory()->create([
            'description' => 'IVA', 'amount' => 500_000, 'date' => '2026-12-10', 'status' => $expenseStatus,
            'paid_at' => $paid ? '2026-11-11 09:00:00' : null,
        ]);
        $obligation = Obligation::factory()->create([
            'type' => 'iva', 'description' => 'IVA', 'due_date' => '2026-12-10', 'amount' => 500_000,
            'status' => $paid ? 'done' : 'todo', 'expense_id' => $expense->id,
        ]);

        return [$obligation, $expense];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function clearedForm(Obligation $obligation, array $extra = []): array
    {
        return array_merge([
            'type' => 'iva', 'description' => 'IVA novo', 'due_date' => '2026-12-20', 'amount' => '',
            'status' => $obligation->status->value,
        ], $extra);
    }

    #[DataProvider('statuses')]
    public function test_clearing_the_amount_keeps_the_expense_by_default(string $status): void
    {
        [$obligation, $expense] = $this->linked($status);

        $this->put("/obligations/{$obligation->id}", $this->clearedForm($obligation))->assertSessionHasNoErrors();

        $obligation->refresh();
        $expense->refresh();
        $this->assertNull($obligation->amount);
        $this->assertSame($expense->id, $obligation->expense_id);
        $this->assertSame(500_000, $expense->amount);
        $this->assertSame('IVA novo', $expense->description);
        $this->assertSame('2026-12-20', $expense->date->toDateString());
    }

    #[DataProvider('statuses')]
    public function test_clearing_the_amount_deletes_the_expense_when_the_user_says_so(string $status): void
    {
        [$obligation, $expense] = $this->linked($status);

        $this->put("/obligations/{$obligation->id}", $this->clearedForm($obligation, ['delete_expense' => true]))
            ->assertSessionHasNoErrors();

        $obligation->refresh();
        $this->assertNull($obligation->amount);
        $this->assertNull($obligation->expense_id);
        $this->assertModelMissing($expense);
    }

    public function test_the_answer_is_ignored_while_the_obligation_keeps_an_amount(): void
    {
        [$obligation, $expense] = $this->linked('pending');

        $this->put("/obligations/{$obligation->id}", $this->clearedForm($obligation, ['amount' => '400', 'delete_expense' => true]))
            ->assertSessionHasNoErrors();

        $this->assertModelExists($expense);
        $this->assertSame($expense->id, $obligation->refresh()->expense_id);
    }

    public function test_clearing_the_amount_without_a_linked_expense_deletes_nothing(): void
    {
        $other = Expense::factory()->create();
        $obligation = Obligation::factory()->create(['amount' => 500_000, 'status' => 'todo', 'expense_id' => null]);

        $this->put("/obligations/{$obligation->id}", $this->clearedForm($obligation, ['delete_expense' => true]))
            ->assertSessionHasNoErrors();

        $this->assertNull($obligation->refresh()->amount);
        $this->assertModelExists($other);
    }

    #[DataProvider('statuses')]
    public function test_deleting_the_obligation_keeps_the_expense_by_default(string $status): void
    {
        [$obligation, $expense] = $this->linked($status);

        $this->delete("/obligations/{$obligation->id}")->assertSessionHasNoErrors();

        $this->assertModelMissing($obligation);
        $this->assertModelExists($expense);
    }

    #[DataProvider('statuses')]
    public function test_deleting_the_obligation_deletes_the_expense_when_the_user_says_so(string $status): void
    {
        [$obligation, $expense] = $this->linked($status);

        $this->delete("/obligations/{$obligation->id}", ['delete_expense' => true])->assertSessionHasNoErrors();

        $this->assertModelMissing($obligation);
        $this->assertModelMissing($expense);
    }

    public function test_deleting_an_obligation_without_a_linked_expense_deletes_no_expense(): void
    {
        $other = Expense::factory()->create();
        $obligation = Obligation::factory()->create(['expense_id' => null]);

        $this->delete("/obligations/{$obligation->id}", ['delete_expense' => true])->assertSessionHasNoErrors();

        $this->assertModelMissing($obligation);
        $this->assertModelExists($other);
    }

    public function test_the_answer_must_be_a_boolean(): void
    {
        [$obligation] = $this->linked('pending');

        $this->delete("/obligations/{$obligation->id}", ['delete_expense' => 'maybe'])->assertSessionHasErrors('delete_expense');
        $this->assertModelExists($obligation);
    }
}
