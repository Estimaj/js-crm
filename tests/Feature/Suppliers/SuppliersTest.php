<?php

namespace Tests\Feature\Suppliers;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuppliersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_old_portuguese_addresses_return_404_without_redirect(): void
    {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->user)->get('/fornecedores')->assertNotFound();
        $this->actingAs($this->user)->get("/fornecedores/{$supplier->id}")->assertNotFound();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Distribuidora Beleza',
            'phone' => '912345678',
            'email' => 'geral@beleza.pt',
            'nif' => '123456789',
        ], $overrides);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $supplier = Supplier::factory()->create();

        $this->get('/suppliers')->assertRedirect('/login');
        $this->get('/suppliers/create')->assertRedirect('/login');
        $this->post('/suppliers', $this->validInput())->assertRedirect('/login');
        $this->get('/suppliers/'.$supplier->id.'/edit')->assertRedirect('/login');
        $this->put('/suppliers/'.$supplier->id, $this->validInput())->assertRedirect('/login');
        $this->delete('/suppliers/'.$supplier->id)->assertRedirect('/login');
    }

    public function test_the_list_shows_suppliers_by_name_without_archived_ones(): void
    {
        Supplier::factory()->create(['name' => 'Zeta', 'phone' => '911111111']);
        Supplier::factory()->create(['name' => 'Alfa']);
        Supplier::factory()->create(['name' => 'Arquivado'])->delete();

        $this->actingAs($this->user)
            ->get('/suppliers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('suppliers/index')
                ->has('suppliers', 2)
                ->where('suppliers.0.name', 'Alfa')
                ->where('suppliers.1.name', 'Zeta')
                ->where('suppliers.1.phone', '911111111'));
    }

    public function test_a_staff_member_can_create_a_supplier(): void
    {
        $this->actingAs($this->user)
            ->post('/suppliers', $this->validInput())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/suppliers');

        $supplier = Supplier::query()->sole();
        $this->assertSame('Distribuidora Beleza', $supplier->name);
        $this->assertSame('912345678', $supplier->phone);
        $this->assertSame('geral@beleza.pt', $supplier->email);
        $this->assertSame('123456789', $supplier->nif);
    }

    public function test_only_the_name_is_required_and_blank_fields_are_stored_as_null(): void
    {
        $this->actingAs($this->user)
            ->post('/suppliers', ['name' => '  Só nome  ', 'phone' => '', 'email' => '', 'nif' => ''])
            ->assertSessionHasNoErrors();

        $supplier = Supplier::query()->sole();
        $this->assertSame('Só nome', $supplier->name);
        $this->assertNull($supplier->phone);
        $this->assertNull($supplier->email);
        $this->assertNull($supplier->nif);
    }

    public function test_the_edit_page_shows_the_supplier(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Alfa', 'nif' => '123456789']);

        $this->actingAs($this->user)
            ->get('/suppliers/'.$supplier->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page
                ->component('suppliers/form')
                ->where('supplier.name', 'Alfa')
                ->where('supplier.nif', '123456789'));
    }

    public function test_a_staff_member_can_edit_a_supplier(): void
    {
        $supplier = Supplier::factory()->create(['phone' => '911111111']);

        $this->actingAs($this->user)
            ->put('/suppliers/'.$supplier->id, $this->validInput(['name' => 'Novo nome', 'phone' => '']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/suppliers');

        $supplier->refresh();
        $this->assertSame('Novo nome', $supplier->name);
        $this->assertNull($supplier->phone);
    }

    public function test_archiving_removes_the_supplier_from_the_list_without_deleting_it(): void
    {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->user)
            ->delete('/suppliers/'.$supplier->id)
            ->assertRedirect('/suppliers');

        $this->assertSoftDeleted($supplier);
        $this->actingAs($this->user)
            ->get('/suppliers')
            ->assertInertia(fn (Assert $page) => $page->has('suppliers', 0));
        $this->actingAs($this->user)->get('/suppliers/'.$supplier->id.'/edit')->assertNotFound();
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(array $input, string $field): void
    {
        $this->actingAs($this->user)
            ->post('/suppliers', $this->validInput($input))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Supplier::query()->count());
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name'],
            'bad email' => [['email' => 'not-an-email'], 'email'],
            'phone too long' => [['phone' => str_repeat('1', 31)], 'phone'],
            'short NIF' => [['nif' => '12345'], 'nif'],
            'NIF with letters' => [['nif' => '12345678A'], 'nif'],
        ];
    }

    public function test_updating_validates_too(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Alfa']);

        $this->actingAs($this->user)
            ->put('/suppliers/'.$supplier->id, $this->validInput(['name' => '']))
            ->assertSessionHasErrors('name');

        $this->assertSame('Alfa', $supplier->fresh()?->name);
    }
}
