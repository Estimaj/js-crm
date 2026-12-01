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

class LinkedExpenseTest extends TestCase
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
            'type' => 'iva',
            'description' => 'Declaração periódica de IVA',
            'due_date' => '2026-12-15',
            'amount' => '1250,5',
            'status' => 'todo',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function offer(array $overrides = []): array
    {
        return array_merge([
            'description' => 'Pagamento de IVA',
            'amount' => '1200',
            'vat_rate' => 0,
            'kind' => 'other',
        ], $overrides);
    }

    public function test_accepting_the_offer_creates_a_pending_expense_dated_on_the_due_date(): void
    {
        $this->post('/obligations', $this->input(['expense' => $this->offer()]))->assertSessionHasNoErrors();

        $obligation = Obligation::firstOrFail();
        $expense = Expense::firstOrFail();
        $this->assertSame($expense->id, $obligation->expense_id);
        $this->assertSame('Pagamento de IVA', $expense->description);
        $this->assertSame(1_200_000, $expense->amount);
        $this->assertSame(0, $expense->vat_rate);
        $this->assertSame(ExpenseKind::Other, $expense->kind);
        $this->assertSame('2026-12-15', $expense->date->toDateString());
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertNull($expense->paid_at);
    }

    public function test_a_done_obligation_gets_a_paid_expense(): void
    {
        $this->post('/obligations', $this->input(['status' => 'done', 'expense' => $this->offer()]));

        $expense = Expense::firstOrFail();
        $this->assertSame(ExpenseStatus::Paid, $expense->status);
        $this->assertNotNull($expense->paid_at);
    }

    public function test_declining_saves_the_obligation_without_an_expense(): void
    {
        $this->post('/obligations', $this->input())->assertSessionHasNoErrors();

        $this->assertNull(Obligation::firstOrFail()->expense_id);
        $this->assertSame(0, Expense::count());
    }

    public function test_an_offer_without_an_amount_creates_nothing(): void
    {
        $this->post('/obligations', $this->input(['amount' => '', 'expense' => $this->offer()]))->assertSessionHasNoErrors();

        $this->assertSame(1, Obligation::count());
        $this->assertSame(0, Expense::count());
    }

    public function test_editing_an_obligation_to_add_an_amount_accepts_the_offer(): void
    {
        $obligation = Obligation::factory()->withoutAmount()->create(['due_date' => '2026-12-15']);

        $this->put("/obligations/{$obligation->id}", $this->input(['expense' => $this->offer()]))->assertSessionHasNoErrors();

        $this->assertSame(Expense::firstOrFail()->id, $obligation->fresh()->expense_id);
    }

    public function test_an_obligation_with_a_linked_expense_never_gets_a_second_one(): void
    {
        $expense = Expense::factory()->create();
        $obligation = Obligation::factory()->create(['expense_id' => $expense->id]);

        $this->put("/obligations/{$obligation->id}", $this->input(['expense' => $this->offer()]))->assertSessionHasNoErrors();

        $this->assertSame(1, Expense::count());
        $this->assertSame($expense->id, $obligation->fresh()->expense_id);
    }

    public function test_deleting_the_expense_clears_the_link_and_the_next_save_offers_again(): void
    {
        $this->post('/obligations', $this->input(['expense' => $this->offer()]));
        $obligation = Obligation::firstOrFail();

        $this->delete('/finance/expenses/'.$obligation->expense_id)->assertSessionHasNoErrors();

        $this->assertNull($obligation->fresh()->expense_id);
        $this->get('/obligations')->assertInertia(fn ($page) => $page->where('obligations.0.has_expense', false));

        $this->put("/obligations/{$obligation->id}", $this->input(['expense' => $this->offer()]));
        $this->assertNotNull($obligation->fresh()->expense_id);
    }

    public function test_the_list_tells_which_obligations_have_a_linked_expense(): void
    {
        $this->post('/obligations', $this->input(['expense' => $this->offer()]));

        $this->get('/obligations')->assertInertia(fn ($page) => $page->where('obligations.0.has_expense', true));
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
    public function test_an_offer_that_breaks_the_expense_rules_saves_nothing(array $overrides): void
    {
        $this->post('/obligations', $this->input(['expense' => $this->offer($overrides)]))->assertSessionHasErrors();

        $this->assertSame(0, Obligation::count());
        $this->assertSame(0, Expense::count());
    }

    public function test_a_failure_while_creating_the_expense_leaves_the_obligation_unsaved(): void
    {
        Expense::creating(fn () => throw new \RuntimeException('boom'));

        $this->withoutExceptionHandling();
        try {
            $this->post('/obligations', $this->input(['expense' => $this->offer()]));
            $this->fail('Expected the save to fail.');
        } catch (\RuntimeException) {
            $this->assertSame(0, Obligation::count());
        }
    }
}
