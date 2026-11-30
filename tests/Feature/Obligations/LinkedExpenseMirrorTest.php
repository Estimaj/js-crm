<?php

namespace Tests\Feature\Obligations;

use App\Enums\ExpenseKind;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Obligation;
use App\Models\User;
use App\Services\Business\BalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkedExpenseMirrorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');
        $this->actingAs(User::factory()->create());
    }

    /** @return array{0: Obligation, 1: Expense} */
    private function linked(string $obligationStatus = 'todo', string $expenseStatus = 'pending'): array
    {
        $expense = Expense::factory()->create([
            'description' => 'Old', 'amount' => 500_000, 'date' => '2026-11-10',
            'vat_rate' => 23, 'kind' => ExpenseKind::Fixed, 'status' => $expenseStatus,
            'paid_at' => $expenseStatus === 'paid' ? '2026-11-11 09:00:00' : null,
        ]);
        $obligation = Obligation::factory()->create([
            'type' => 'iva', 'description' => 'Old', 'due_date' => '2026-11-10',
            'amount' => 500_000, 'status' => $obligationStatus, 'expense_id' => $expense->id,
        ]);

        return [$obligation, $expense];
    }

    /** @param array<string, mixed> $overrides */
    private function save(Obligation $obligation, array $overrides = []): void
    {
        $this->put("/obligations/{$obligation->id}", array_merge([
            'type' => 'iva',
            'description' => 'Nova descrição',
            'due_date' => '2026-12-15',
            'amount' => '1250,5',
            'status' => 'todo',
        ], $overrides))->assertSessionHasNoErrors();
    }

    /** @return array{expected_balance: int, profit: int} */
    private function figures(string $month): array
    {
        $start = CarbonImmutable::parse("$month-01", 'Europe/Lisbon');

        return (new BalanceService)->between($start, $start->endOfMonth());
    }

    public function test_saving_updates_description_amount_due_date_and_status(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->save($obligation, ['status' => 'done']);

        $expense->refresh();
        $this->assertSame('Nova descrição', $expense->description);
        $this->assertSame(1_250_500, $expense->amount);
        $this->assertSame('2026-12-15', $expense->date->toDateString());
        $this->assertSame(ExpenseStatus::Paid, $expense->status);
    }

    public function test_to_do_maps_to_pending_and_clears_paid_at(): void
    {
        [$obligation, $expense] = $this->linked('done', 'paid');

        $this->save($obligation, ['status' => 'todo']);

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertNull($expense->paid_at);
    }

    public function test_turning_paid_stamps_paid_at_and_a_paid_expense_keeps_its_stamp(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->save($obligation, ['status' => 'done']);
        $this->assertSame('2026-11-23 12:00:00', $expense->refresh()->paid_at->format('Y-m-d H:i:s'));

        $this->travelTo('2026-11-25 12:00:00');
        $this->save($obligation, ['status' => 'done', 'description' => 'Corrigida']);
        $this->assertSame('2026-11-23 12:00:00', $expense->refresh()->paid_at->format('Y-m-d H:i:s'));
        $this->assertSame('Corrigida', $expense->description);
    }

    public function test_an_empty_amount_leaves_the_last_amount_and_updates_the_rest(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->save($obligation, ['amount' => '']);

        $expense->refresh();
        $this->assertSame(500_000, $expense->amount);
        $this->assertSame('Nova descrição', $expense->description);
        $this->assertSame('2026-12-15', $expense->date->toDateString());
    }

    public function test_a_save_never_changes_vat_or_kind(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->save($obligation, ['type' => 'irs']);

        $expense->refresh();
        $this->assertSame(23, $expense->vat_rate);
        $this->assertSame(ExpenseKind::Fixed, $expense->kind);
    }

    public function test_despesas_edits_to_mirrored_fields_are_overwritten_but_vat_and_kind_survive(): void
    {
        [$obligation, $expense] = $this->linked();

        $this->put("/finance/expenses/{$expense->id}", [
            'description' => 'Editada', 'amount' => '999', 'date' => '2026-11-02',
            'vat_rate' => 0, 'kind' => 'variable', 'status' => 'paid',
        ])->assertSessionHasNoErrors();

        $obligation->refresh();
        $this->assertSame(500_000, $obligation->amount);
        $this->assertSame('todo', $obligation->status->value);

        $this->save($obligation);

        $expense->refresh();
        $this->assertSame('Nova descrição', $expense->description);
        $this->assertSame(1_250_500, $expense->amount);
        $this->assertSame('2026-12-15', $expense->date->toDateString());
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertSame(0, $expense->vat_rate);
        $this->assertSame(ExpenseKind::Variable, $expense->kind);
    }

    public function test_a_paid_linked_expense_is_still_updated_by_a_later_save(): void
    {
        [$obligation, $expense] = $this->linked('done', 'paid');

        $this->save($obligation, ['status' => 'done', 'amount' => '700']);

        $this->assertSame(700_000, $expense->refresh()->amount);
    }

    public function test_a_pending_linked_expense_counts_in_expected_balance_not_profit_and_a_paid_one_in_profit(): void
    {
        [$obligation] = $this->linked();
        $this->save($obligation, ['amount' => '100']);

        $this->assertSame(-100_000, $this->figures('2026-12')['expected_balance']);
        $this->assertSame(0, $this->figures('2026-12')['profit']);
        $this->assertSame(0, $this->figures('2026-11')['expected_balance']);

        $this->save($obligation, ['amount' => '100', 'status' => 'done']);

        $this->assertSame(-100_000, $this->figures('2026-12')['profit']);
    }

    public function test_the_obligations_own_amount_counts_nowhere(): void
    {
        $obligation = Obligation::factory()->create(['amount' => 900_000, 'due_date' => '2026-12-15']);

        $this->save($obligation);

        $this->assertSame(0, $this->figures('2026-12')['expected_balance']);
        $this->assertSame(0, $this->figures('2026-12')['profit']);
    }
}
