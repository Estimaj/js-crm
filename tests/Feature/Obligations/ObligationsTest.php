<?php

namespace Tests\Feature\Obligations;

use App\Models\Expense;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ObligationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-25 12:00:00');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/obligations')->assertRedirect('/login');
    }

    public function test_the_old_portuguese_address_no_longer_exists(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/obrigacoes')->assertNotFound();
    }

    public function test_to_do_obligations_come_first_by_due_date_then_done_ones(): void
    {
        $this->actingAs(User::factory()->create());
        Obligation::factory()->done()->create(['description' => 'Feita cedo', 'due_date' => '2026-10-01']);
        Obligation::factory()->create(['description' => 'Tarde', 'due_date' => '2027-02-01']);
        Obligation::factory()->done()->create(['description' => 'Feita tarde', 'due_date' => '2026-12-01']);
        Obligation::factory()->create(['description' => 'Cedo', 'due_date' => '2026-11-01']);

        $this->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('obligations')
                ->where('obligations.0.description', 'Cedo')
                ->where('obligations.1.description', 'Tarde')
                ->where('obligations.2.description', 'Feita cedo')
                ->where('obligations.3.description', 'Feita tarde')
            );
    }

    public function test_each_row_carries_its_type_due_date_amount_and_status(): void
    {
        $this->actingAs(User::factory()->create());
        Obligation::factory()->socialSecurity()->create(['description' => 'Contribuições', 'due_date' => '2026-12-20', 'amount' => 123_450]);
        Obligation::factory()->irs()->withoutAmount()->done()->create(['due_date' => '2027-06-30']);

        $this->get('/obligations')
            ->assertInertia(fn (Assert $page) => $page
                ->where('obligations.0.type', 'Segurança Social')
                ->where('obligations.0.due_date', '20/12/2026')
                ->where('obligations.0.amount', "123,45\u{00A0}€")
                ->where('obligations.0.status_label', 'Por tratar')
                ->where('obligations.1.type', 'IRS')
                ->where('obligations.1.amount', 'a confirmar')
                ->where('obligations.1.amount_input', '')
                ->where('obligations.1.status_label', 'Tratada')
            );
    }

    public function test_each_row_carries_the_status_of_its_linked_expense_or_none(): void
    {
        $this->actingAs(User::factory()->create());
        Obligation::factory()->create(['description' => 'A', 'due_date' => '2026-12-01', 'expense_id' => Expense::factory()->pending()->create()->id]);
        Obligation::factory()->create(['description' => 'B', 'due_date' => '2026-12-02', 'expense_id' => Expense::factory()->paid()->create()->id]);
        Obligation::factory()->create(['description' => 'C', 'due_date' => '2026-12-03']);

        $this->get('/obligations')
            ->assertInertia(fn (Assert $page) => $page
                ->where('obligations.0.expense_status', 'pending')
                ->where('obligations.1.expense_status', 'paid')
                ->where('obligations.2.expense_status', null)
            );
    }

    public function test_the_expense_status_follows_mark_done_set_to_todo_and_save(): void
    {
        $this->actingAs(User::factory()->create());
        $obligation = Obligation::factory()->create(['due_date' => '2026-12-01', 'amount' => 50_000, 'expense_id' => Expense::factory()->pending()->create()->id]);

        $this->post("/obligations/{$obligation->id}/done");
        $this->get('/obligations')->assertInertia(fn (Assert $page) => $page->where('obligations.0.expense_status', 'paid'));

        $this->put("/obligations/{$obligation->id}", [
            'type' => $obligation->type->value,
            'description' => 'Nova',
            'due_date' => '2026-12-01',
            'amount' => '500,00',
            'status' => 'todo',
        ]);
        $this->get('/obligations')->assertInertia(fn (Assert $page) => $page->where('obligations.0.expense_status', 'pending'));

        $this->put("/obligations/{$obligation->id}", [
            'type' => $obligation->type->value,
            'description' => 'Nova',
            'due_date' => '2026-12-01',
            'amount' => '500,00',
            'status' => 'done',
        ]);
        $this->get('/obligations')->assertInertia(fn (Assert $page) => $page->where('obligations.0.expense_status', 'paid'));
    }

    public function test_the_tones_follow_the_status_and_the_due_date(): void
    {
        $this->actingAs(User::factory()->create());
        Obligation::factory()->create(['description' => 'ontem', 'due_date' => '2026-11-24']);
        Obligation::factory()->create(['description' => 'hoje', 'due_date' => '2026-11-25']);
        Obligation::factory()->create(['description' => 'um mês', 'due_date' => '2026-12-25']);
        Obligation::factory()->create(['description' => 'um mês e um dia', 'due_date' => '2026-12-26']);
        Obligation::factory()->done()->create(['description' => 'tratada', 'due_date' => '2026-11-01']);

        $this->get('/obligations')
            ->assertInertia(fn (Assert $page) => $page
                ->where('obligations.0.tone', 'danger')
                ->where('obligations.1.tone', 'warning')
                ->where('obligations.2.tone', 'warning')
                ->where('obligations.3.tone', 'neutral')
                ->where('obligations.4.tone', 'neutral')
            );
    }

    public function test_the_cards_summarise_the_to_do_obligations(): void
    {
        $this->actingAs(User::factory()->create());
        Obligation::factory()->create(['due_date' => '2026-12-20', 'amount' => 100_000]);
        Obligation::factory()->create(['due_date' => '2026-12-05', 'amount' => 50_500]);
        Obligation::factory()->withoutAmount()->create(['due_date' => '2027-01-10']);
        Obligation::factory()->done()->create(['due_date' => '2026-10-01', 'amount' => 999_000]);

        $this->get('/obligations')
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.todo_count', 3)
                ->where('cards.next_due', '05/12/2026')
                ->where('cards.todo_amount', "150,50\u{00A0}€")
            );
    }

    public function test_the_cards_with_nothing_to_do(): void
    {
        $this->actingAs(User::factory()->create());
        Obligation::factory()->done()->create(['amount' => 999_000]);

        $this->get('/obligations')
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.todo_count', 0)
                ->where('cards.next_due', '—')
                ->where('cards.todo_amount', "0,00\u{00A0}€")
            );
    }
}
