<?php

namespace Tests\Feature\Obligations;

use App\Enums\ObligationStatus;
use App\Enums\ObligationType;
use App\Models\Obligation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObligationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_factory_builds_a_to_do_obligation_with_casts(): void
    {
        $obligation = Obligation::factory()->create(['amount' => 12_500, 'due_date' => '2026-12-15'])->fresh();

        $this->assertSame(ObligationType::Other, $obligation->type);
        $this->assertSame(ObligationStatus::Todo, $obligation->status);
        $this->assertSame(12_500, $obligation->amount);
        $this->assertSame('2026-12-15', $obligation->due_date->toDateString());
    }

    public function test_the_factory_states_set_the_type_the_status_and_an_empty_amount(): void
    {
        $this->assertSame(ObligationType::Iva, Obligation::factory()->iva()->create()->type);
        $this->assertSame(ObligationType::SocialSecurity, Obligation::factory()->socialSecurity()->create()->type);
        $this->assertSame(ObligationType::Irs, Obligation::factory()->irs()->create()->type);
        $this->assertSame(ObligationType::Other, Obligation::factory()->other()->create()->type);
        $this->assertSame(ObligationStatus::Done, Obligation::factory()->done()->create()->status);
        $this->assertSame(ObligationStatus::Todo, Obligation::factory()->done()->todo()->create()->status);
        $this->assertNull(Obligation::factory()->withoutAmount()->create()->amount);
    }

    public function test_the_enums_have_portuguese_labels(): void
    {
        $this->assertSame(['IVA', 'Segurança Social', 'IRS', 'Outra'], array_map(fn (ObligationType $type) => $type->label(), ObligationType::cases()));
        $this->assertSame(['Por tratar', 'Tratada'], array_map(fn (ObligationStatus $status) => $status->label(), ObligationStatus::cases()));
    }
}
