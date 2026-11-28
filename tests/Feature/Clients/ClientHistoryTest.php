<?php

namespace Tests\Feature\Clients;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-23 12:00:00');
        $this->user = User::factory()->create(['name' => 'Ana']);
        $this->client = Client::factory()->create(['name' => 'Rita', 'notes' => 'Alergia a amoníaco', 'colour_formula' => '6.3 + 20vol']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $attributes */
    private function appointment(string $status, string $startsAt, array $attributes = [], ?Client $client = null): Appointment
    {
        $start = CarbonImmutable::parse($startsAt);

        return Appointment::factory()->create([
            'client_id' => ($client ?? $this->client)->id,
            'user_id' => $this->user->id,
            'status' => $status,
            'starts_at' => $start,
            'ends_at' => $start->addHour(),
            ...$attributes,
        ]);
    }

    private function history(?Client $client = null)
    {
        return $this->actingAs($this->user)->get('/clients/'.($client ?? $this->client)->id);
    }

    private function euro(string $amount): string
    {
        return $amount."\u{00A0}€";
    }

    public function test_shows_details_notes_and_client_colour_formula(): void
    {
        $this->history()->assertInertia(fn (Assert $page) => $page
            ->component('clients/history')
            ->where('client.name', 'Rita')
            ->where('client.notes', 'Alergia a amoníaco')
            ->where('client.colour_formula', '6.3 + 20vol'));
    }

    public function test_requires_login(): void
    {
        $this->get('/clients/'.$this->client->id)->assertRedirect('/login');
    }

    public function test_lists_visits_newest_first_with_service_staff_formula_and_notes(): void
    {
        $colour = Service::factory()->create(['name' => 'Coloração']);
        $this->appointment('completed', '2026-10-01 10:00:00');
        $this->appointment('completed', '2026-11-10 10:00:00', ['service_id' => $colour->id, 'colour_formula' => '7.1', 'notes' => 'Raízes']);
        $this->appointment('pending', '2026-11-05 10:00:00');
        $this->appointment('completed', '2026-11-11 10:00:00', [], Client::factory()->create());

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->has('visits', 2)
            ->where('visits.0.date', '10/11/2026')
            ->where('visits.0.service', 'Coloração')
            ->where('visits.0.staff', 'Ana')
            ->where('visits.0.colour_formula', '7.1')
            ->where('visits.0.notes', 'Raízes')
            ->where('visits.1.date', '01/10/2026'));
    }

    public function test_lists_upcoming_soonest_first(): void
    {
        $this->appointment('confirmed', '2026-12-10 10:00:00');
        $this->appointment('pending', '2026-11-25 10:00:00');
        $this->appointment('cancelled', '2026-11-30 10:00:00');
        // Past and not completed, and a no-show: in neither list.
        $this->appointment('pending', '2026-11-01 10:00:00');
        $this->appointment('no_show', '2026-11-02 10:00:00');
        // A future Appointment that is Completed is a Visit, not upcoming.
        $this->appointment('completed', '2026-12-20 10:00:00');

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->has('upcoming', 2)
            ->where('upcoming.0.date', '25/11/2026')
            ->where('upcoming.0.status', 'pending')
            ->where('upcoming.1.date', '10/12/2026'));
    }

    public function test_value_by_service_sums_completed_visits_only(): void
    {
        $cut = Service::factory()->create(['name' => 'Corte']);
        $colour = Service::factory()->create(['name' => 'Coloração']);
        $this->appointment('completed', '2026-10-01 10:00:00', ['service_id' => $cut->id, 'price' => 20_000]);
        $this->appointment('completed', '2026-10-15 10:00:00', ['service_id' => $cut->id, 'price' => 25_500]);
        $this->appointment('completed', '2026-11-01 10:00:00', ['service_id' => $colour->id, 'price' => 60_000]);
        $this->appointment('cancelled', '2026-11-02 10:00:00', ['service_id' => $cut->id, 'price' => 99_000]);

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->has('value_by_service', 2)
            ->where('value_by_service.0.service', 'Coloração')
            ->where('value_by_service.0.visits', 1)
            ->where('value_by_service.0.total_label', $this->euro('60,00'))
            ->where('value_by_service.1.service', 'Corte')
            ->where('value_by_service.1.visits', 2)
            ->where('value_by_service.1.total_label', $this->euro('45,50'))
            ->where('total_label', $this->euro('105,50')));
    }

    public function test_visit_count_and_average_ticket_ignore_other_statuses(): void
    {
        $this->appointment('completed', '2026-10-01 10:00:00', ['price' => 20_000]);
        $this->appointment('completed', '2026-10-02 10:00:00', ['price' => 25_000]);
        $this->appointment('cancelled', '2026-10-03 10:00:00', ['price' => 90_000]);
        $this->appointment('no_show', '2026-10-04 10:00:00', ['price' => 90_000]);

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->where('visit_count', 2)
            ->where('average_label', $this->euro('22,50')));
    }

    public function test_average_ticket_is_empty_without_visits(): void
    {
        $this->appointment('pending', '2026-12-01 10:00:00');

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->where('visit_count', 0)
            ->where('average_label', null));
    }

    public function test_outstanding_balance_is_what_visits_still_owe(): void
    {
        $paidInPart = $this->appointment('completed', '2026-10-03 10:00:00', ['price' => 30_000]);
        Payment::factory()->create(['appointment_id' => $paidInPart->id, 'amount' => 10_000]);
        $paid = $this->appointment('completed', '2026-10-02 10:00:00', ['price' => 20_000]);
        Payment::factory()->create(['appointment_id' => $paid->id, 'amount' => 25_000]);
        $unpaid = $this->appointment('completed', '2026-10-01 10:00:00', ['price' => 5_000]);
        Payment::factory()->create(['appointment_id' => $unpaid->id, 'amount' => 5_000])->delete();
        // Not a Visit yet: owes nothing.
        $this->appointment('confirmed', '2026-12-01 10:00:00', ['price' => 40_000]);

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->where('outstanding_label', $this->euro('25,00'))
            ->where('visits.0.outstanding_label', $this->euro('20,00'))
            ->where('visits.0.owes', true)
            ->where('visits.1.owes', false)
            ->where('visits.1.outstanding_label', $this->euro('0,00'))
            ->where('visits.2.outstanding_label', $this->euro('5,00')));
    }

    public function test_shows_only_this_clients_files(): void
    {
        ClientFile::factory()->create(['client_id' => $this->client->id, 'uploaded_by' => $this->user->id, 'original_name' => 'consent.pdf']);
        ClientFile::factory()->create();

        $this->history()->assertInertia(fn (Assert $page) => $page
            ->has('files', 1)
            ->where('files.0.name', 'consent.pdf'));
    }

    public function test_archived_clients_history_still_opens(): void
    {
        $this->client->delete();

        $this->history()->assertOk();
    }

    public function test_appointments_page_opens_booking_for_the_client_in_the_url(): void
    {
        $this->actingAs($this->user)->get('/appointments?client='.$this->client->id)
            ->assertInertia(fn (Assert $page) => $page->where('book_client', $this->client->id));

        $this->actingAs($this->user)->get('/appointments?client=999999')
            ->assertInertia(fn (Assert $page) => $page->where('book_client', null));
    }
}
