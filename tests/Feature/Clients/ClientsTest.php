<?php

namespace Tests\Feature\Clients;

use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientsTest extends TestCase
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
        $client = Client::factory()->create();

        $this->actingAs($this->user)->get('/clientes')->assertNotFound();
        $this->actingAs($this->user)->get("/clientes/{$client->id}")->assertNotFound();
        $this->actingAs($this->user)->get("/clientes/{$client->id}/ficheiros/1")->assertNotFound();
        $this->actingAs($this->user)->post("/clientes/{$client->id}/ficheiros")->assertNotFound();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Maria Silva',
            'phone' => '912345678',
            'email' => 'maria@exemplo.pt',
            'nif' => '123456789',
            'birth_date' => '1990-05-17',
            'notes' => 'Alergia a amoníaco.',
        ], $overrides);
    }

    private function appointment(Client $client, string $status, string $startsAt, bool $archived = false): void
    {
        $service = Service::factory()->create();

        DB::table('appointments')->insert([
            'client_id' => $client->id,
            'user_id' => $this->user->id,
            'service_id' => $service->id,
            'service_category_id' => $service->service_category_id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt,
            'status' => $status,
            'price' => 10000,
            'duration_minutes' => 30,
            'hourly_rate' => 10000,
            'deleted_at' => $archived ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $client = Client::factory()->create();

        $this->get('/clients')->assertRedirect('/login');
        $this->get('/clients/create')->assertRedirect('/login');
        $this->post('/clients', $this->validInput())->assertRedirect('/login');
        $this->get('/clients/'.$client->id.'/edit')->assertRedirect('/login');
        $this->put('/clients/'.$client->id, $this->validInput())->assertRedirect('/login');
        $this->delete('/clients/'.$client->id)->assertRedirect('/login');
    }

    public function test_the_list_shows_clients_by_name_without_archived_ones(): void
    {
        Client::factory()->create(['name' => 'Zeta', 'phone' => '911111111']);
        Client::factory()->create(['name' => 'Alfa']);
        Client::factory()->create(['name' => 'Arquivada'])->delete();

        $this->actingAs($this->user)
            ->get('/clients')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/index')
                ->has('clients.data', 2)
                ->where('clients.data.0.name', 'Alfa')
                ->where('clients.data.1.name', 'Zeta')
                ->where('clients.data.1.phone', '911111111')
                ->where('clients.data.1.last_visit', null));
    }

    public function test_a_staff_member_can_create_a_client(): void
    {
        $this->actingAs($this->user)
            ->post('/clients', $this->validInput())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/clients');

        $client = Client::query()->sole();
        $this->assertSame('Maria Silva', $client->name);
        $this->assertSame('912345678', $client->phone);
        $this->assertSame('maria@exemplo.pt', $client->email);
        $this->assertSame('123456789', $client->nif);
        $this->assertSame('1990-05-17', $client->birth_date->toDateString());
        $this->assertSame('Alergia a amoníaco.', $client->notes);
    }

    public function test_a_client_needs_only_a_name(): void
    {
        $this->actingAs($this->user)
            ->post('/clients', ['name' => '  Ana  ', 'phone' => '', 'email' => '', 'nif' => '', 'birth_date' => '', 'notes' => ''])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/clients');

        $client = Client::query()->sole();
        $this->assertSame('Ana', $client->name);
        $this->assertNull($client->phone);
        $this->assertNull($client->email);
        $this->assertNull($client->nif);
        $this->assertNull($client->birth_date);
        $this->assertNull($client->notes);
    }

    public function test_two_clients_may_share_a_name_and_a_phone(): void
    {
        $this->actingAs($this->user)->post('/clients', $this->validInput())->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post('/clients', $this->validInput())->assertSessionHasNoErrors();

        $this->assertSame(2, Client::query()->count());
    }

    public function test_saving_a_client_whose_name_or_phone_already_exists_still_creates_a_second_client(): void
    {
        Client::factory()->create(['name' => 'Maria Silva', 'phone' => '912345678']);

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['phone' => '210000000']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/clients');

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['name' => 'Joana Lopes']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/clients');

        $this->assertSame(3, Client::query()->count());
    }

    public function test_validation_rejects_bad_input(): void
    {
        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['name' => '']))
            ->assertSessionHasErrors('name');

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['email' => 'not-an-email']))
            ->assertSessionHasErrors('email');

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['nif' => '12345']))
            ->assertSessionHasErrors('nif');

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['birth_date' => 'ontem']))
            ->assertSessionHasErrors('birth_date');

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['birth_date' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('birth_date');

        $this->actingAs($this->user)
            ->post('/clients', $this->validInput(['phone' => str_repeat('9', 31)]))
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, Client::query()->count());
    }

    public function test_a_staff_member_can_edit_a_client(): void
    {
        $client = Client::factory()->create(['name' => 'Antes', 'birth_date' => '1980-01-02']);

        $this->actingAs($this->user)
            ->get('/clients/'.$client->id.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/form')
                ->where('client.name', 'Antes')
                ->where('client.birth_date', '1980-01-02'));

        $this->actingAs($this->user)
            ->put('/clients/'.$client->id, $this->validInput(['name' => 'Depois']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/clients');

        $this->assertSame('Depois', $client->fresh()->name);
    }

    public function test_editing_validates_the_input(): void
    {
        $client = Client::factory()->create(['name' => 'Antes']);

        $this->actingAs($this->user)
            ->put('/clients/'.$client->id, $this->validInput(['name' => '']))
            ->assertSessionHasErrors('name');

        $this->assertSame('Antes', $client->fresh()->name);
    }

    public function test_archiving_removes_the_client_from_the_list_but_keeps_their_history(): void
    {
        $client = Client::factory()->create(['name' => 'Maria']);
        $this->appointment($client, 'completed', '2026-11-01 10:00:00');

        $this->actingAs($this->user)
            ->delete('/clients/'.$client->id)
            ->assertRedirect('/clients');

        $this->actingAs($this->user)
            ->get('/clients')
            ->assertInertia(fn (Assert $page) => $page->has('clients.data', 0));

        $this->assertSoftDeleted($client);
        $this->assertSame(1, DB::table('appointments')->where('client_id', $client->id)->count());
    }

    public function test_an_archived_client_cannot_be_edited(): void
    {
        $client = Client::factory()->create();
        $client->delete();

        $this->actingAs($this->user)->get('/clients/'.$client->id.'/edit')->assertNotFound();
        $this->actingAs($this->user)->put('/clients/'.$client->id, $this->validInput())->assertNotFound();
    }

    public function test_search_matches_name_or_phone(): void
    {
        Client::factory()->create(['name' => 'Maria Silva', 'phone' => '911111111']);
        Client::factory()->create(['name' => 'Joana', 'phone' => '922222222']);
        Client::factory()->create(['name' => 'Rita', 'phone' => '933333333']);

        $this->actingAs($this->user)
            ->get('/clients?search=mari')
            ->assertInertia(fn (Assert $page) => $page
                ->where('search', 'mari')
                ->has('clients.data', 1)
                ->where('clients.data.0.name', 'Maria Silva'));

        $this->actingAs($this->user)
            ->get('/clients?search=2222')
            ->assertInertia(fn (Assert $page) => $page
                ->has('clients.data', 1)
                ->where('clients.data.0.name', 'Joana'));
    }

    public function test_search_treats_wildcards_literally(): void
    {
        Client::factory()->create(['name' => '100% Cliente']);
        Client::factory()->create(['name' => 'Outra']);

        $this->actingAs($this->user)
            ->get('/clients?search=%25')
            ->assertInertia(fn (Assert $page) => $page
                ->has('clients.data', 1)
                ->where('clients.data.0.name', '100% Cliente'));
    }

    public function test_search_does_not_return_archived_clients(): void
    {
        Client::factory()->create(['name' => 'Maria'])->delete();

        $this->actingAs($this->user)
            ->get('/clients?search=maria')
            ->assertInertia(fn (Assert $page) => $page->has('clients.data', 0));
    }

    public function test_sorting_by_last_visit_puts_the_most_recent_first_and_clients_without_one_last(): void
    {
        $old = Client::factory()->create(['name' => 'Antiga']);
        $recent = Client::factory()->create(['name' => 'Recente']);
        $never = Client::factory()->create(['name' => 'Aaa Sem Visitas']);
        $onlyOpen = Client::factory()->create(['name' => 'Aab Marcada']);

        $this->appointment($old, 'completed', '2026-01-10 10:00:00');
        $this->appointment($recent, 'completed', '2026-02-05 15:30:00');
        $this->appointment($recent, 'completed', '2026-01-01 09:00:00');
        $this->appointment($recent, 'cancelled', '2026-06-01 09:00:00');
        $this->appointment($recent, 'completed', '2026-09-01 09:00:00', archived: true);
        $this->appointment($onlyOpen, 'pending', '2026-03-01 09:00:00');

        $this->actingAs($this->user)
            ->get('/clients?sort=visit')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sort', 'visit')
                ->where('clients.data.0.name', 'Recente')
                ->where('clients.data.0.last_visit', '05/02/2026')
                ->where('clients.data.1.name', 'Antiga')
                ->where('clients.data.1.last_visit', '10/01/2026')
                ->where('clients.data.2.name', 'Aaa Sem Visitas')
                ->where('clients.data.2.last_visit', null)
                ->where('clients.data.3.name', 'Aab Marcada'));
    }

    public function test_a_late_evening_visit_shows_on_the_day_it_happened(): void
    {
        $client = Client::factory()->create();

        // Stored in app.timezone (Europe/Lisbon, UTC+1 in July): 23:30 is still the 10th.
        $this->appointment($client, 'completed', '2026-07-10 23:30:00');

        $this->actingAs($this->user)
            ->get('/clients')
            ->assertInertia(fn (Assert $page) => $page->where('clients.data.0.last_visit', '10/07/2026'));
    }

    public function test_an_unknown_sort_falls_back_to_name(): void
    {
        Client::factory()->create(['name' => 'Zeta']);
        Client::factory()->create(['name' => 'Alfa']);

        $this->actingAs($this->user)
            ->get('/clients?sort=nonsense')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sort', 'name')
                ->where('clients.data.0.name', 'Alfa'));
    }

    public function test_visits_counts_only_completed_appointments(): void
    {
        $client = Client::factory()->create();
        $this->appointment($client, 'completed', '2026-01-10 10:00:00');
        $this->appointment($client, 'completed', '2026-01-11 10:00:00');
        $this->appointment($client, 'completed', '2026-01-12 10:00:00', archived: true);
        $this->appointment($client, 'cancelled', '2026-01-13 10:00:00');
        $this->appointment($client, 'no_show', '2026-01-14 10:00:00');
        $this->appointment($client, 'pending', '2026-01-15 10:00:00');

        $this->actingAs($this->user)->get('/clients')
            ->assertInertia(fn (Assert $page) => $page->where('clients.data.0.visits', 2));
    }

    public function test_the_list_is_split_into_pages_of_15_keeping_search_and_sort(): void
    {
        foreach (range(1, 17) as $n) {
            Client::factory()->create(['name' => sprintf('Maria %02d', $n)]);
        }
        Client::factory()->create(['name' => 'Outra']);

        $this->actingAs($this->user)->get('/clients?search=maria&sort=visit&page=2')
            ->assertInertia(fn (Assert $page) => $page
                ->has('clients.data', 2)
                ->where('clients.total', 17)
                ->where('clients.current_page', 2)
                ->where('clients.prev_page_url', fn ($url) => str_contains($url, 'search=maria') && str_contains($url, 'sort=visit'))
                ->where('search', 'maria')
                ->where('sort', 'visit'));
    }

    public function test_the_summary_counts_clients_and_those_created_this_month(): void
    {
        CarbonImmutable::setTestNow('2026-11-23 12:00:00');
        Client::factory()->create(['created_at' => '2026-10-31 23:00:00']);
        Client::factory()->create(['created_at' => '2026-11-01 08:00:00']);
        Client::factory()->create(['created_at' => '2026-11-20 08:00:00']);
        Client::factory()->create(['created_at' => '2026-11-21 08:00:00'])->delete();

        $this->actingAs($this->user)->get('/clients')
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.clients', 3)
                ->where('summary.new_this_month', 2));

        CarbonImmutable::setTestNow();
    }

    public function test_the_returning_share_is_of_clients_with_a_visit_in_the_last_90_days(): void
    {
        CarbonImmutable::setTestNow('2026-11-23 12:00:00');
        $returning = Client::factory()->create();
        $this->appointment($returning, 'completed', '2026-03-01 10:00:00');
        $this->appointment($returning, 'completed', '2026-11-01 10:00:00');
        $firstTimer = Client::factory()->create();
        $this->appointment($firstTimer, 'completed', '2026-11-02 10:00:00');
        // Only old Visits: outside the 90 days, so not counted either way.
        $lapsed = Client::factory()->create();
        $this->appointment($lapsed, 'completed', '2026-01-01 10:00:00');
        $this->appointment($lapsed, 'completed', '2026-02-01 10:00:00');
        // Not a Visit.
        $this->appointment(Client::factory()->create(), 'cancelled', '2026-11-03 10:00:00');

        $this->actingAs($this->user)->get('/clients')
            ->assertInertia(fn (Assert $page) => $page->where('summary.returning_share', 50));

        CarbonImmutable::setTestNow();
    }

    public function test_the_returning_share_is_empty_without_recent_visits(): void
    {
        CarbonImmutable::setTestNow('2026-11-23 12:00:00');
        $this->appointment(Client::factory()->create(), 'completed', '2026-01-01 10:00:00');

        $this->actingAs($this->user)->get('/clients')
            ->assertInertia(fn (Assert $page) => $page->where('summary.returning_share', null));

        CarbonImmutable::setTestNow();
    }

    public function test_sidebar_links_to_clients(): void
    {
        $this->assertStringContainsString("url: '/clients'", file_get_contents(resource_path('js/components/app-sidebar.tsx')));
    }
}
