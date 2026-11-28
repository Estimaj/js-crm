<?php

namespace Tests\Feature\Obligations;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObligationActionsTest extends TestCase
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

    public function test_guests_cannot_use_the_actions(): void
    {
        $obligation = Obligation::factory()->create();
        auth()->logout();

        $this->post('/obligations', $this->input())->assertRedirect('/login');
        $this->put("/obligations/{$obligation->id}", $this->input())->assertRedirect('/login');
        $this->post("/obligations/{$obligation->id}/done")->assertRedirect('/login');
        $this->delete("/obligations/{$obligation->id}")->assertRedirect('/login');
        $this->assertSame(1, Obligation::count());
    }

    public function test_create_stores_the_obligation_with_the_amount_in_thousandths(): void
    {
        $this->post('/obligations', $this->input(['description' => '  Declaração IVA  ']))->assertRedirect();

        $obligation = Obligation::firstOrFail();
        $this->assertSame(ObligationType::Iva, $obligation->type);
        $this->assertSame('Declaração IVA', $obligation->description);
        $this->assertSame('2026-12-15', $obligation->due_date->toDateString());
        $this->assertSame(1_250_500, $obligation->amount);
        $this->assertSame(ObligationStatus::Todo, $obligation->status);
    }

    public function test_create_with_an_empty_amount(): void
    {
        $this->post('/obligations', $this->input(['amount' => '']))->assertSessionHasNoErrors();
        $this->post('/obligations', collect($this->input())->except('amount')->all())->assertSessionHasNoErrors();

        $this->assertSame(2, Obligation::count());
        $this->assertNull(Obligation::query()->orderBy('id')->first()?->amount);
        $this->assertNull(Obligation::query()->orderByDesc('id')->first()?->amount);
    }

    public function test_create_rejects_bad_input(): void
    {
        $this->post('/obligations', $this->input(['type' => 'tax', 'description' => '', 'due_date' => '15/12/2026', 'amount' => '0', 'status' => 'x']))
            ->assertSessionHasErrors(['type', 'description', 'due_date', 'amount', 'status']);

        $this->assertSame(0, Obligation::count());
    }

    public function test_update_changes_every_field(): void
    {
        $obligation = Obligation::factory()->irs()->create(['description' => 'Antiga', 'due_date' => '2026-11-01', 'amount' => 5_000]);

        $this->put("/obligations/{$obligation->id}", $this->input([
            'type' => 'social_security',
            'description' => 'Contribuições',
            'due_date' => '2027-01-20',
            'amount' => '',
            'status' => 'done',
        ]))->assertRedirect();

        $obligation->refresh();
        $this->assertSame(ObligationType::SocialSecurity, $obligation->type);
        $this->assertSame('Contribuições', $obligation->description);
        $this->assertSame('2027-01-20', $obligation->due_date->toDateString());
        $this->assertNull($obligation->amount);
        $this->assertSame(ObligationStatus::Done, $obligation->status);
    }

    public function test_mark_done_changes_only_the_status(): void
    {
        $obligation = Obligation::factory()->iva()->create(['amount' => 5_000, 'due_date' => '2026-12-01']);

        $this->post("/obligations/{$obligation->id}/done")->assertRedirect();

        $obligation->refresh();
        $this->assertSame(ObligationStatus::Done, $obligation->status);
        $this->assertSame(5_000, $obligation->amount);
        $this->assertSame('2026-12-01', $obligation->due_date->toDateString());
    }

    public function test_delete_removes_the_obligation(): void
    {
        $obligation = Obligation::factory()->create();

        $this->delete("/obligations/{$obligation->id}")->assertRedirect();

        $this->assertDatabaseMissing('obligations', ['id' => $obligation->id]);
    }
}
