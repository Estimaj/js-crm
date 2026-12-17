<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Setting::current()->update(['hourly_rate' => 12_000]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function booking(Client $client, Service $service, array $overrides = []): array
    {
        return array_merge([
            'client_id' => $client->id,
            'service_id' => $service->id,
            'date' => '2026-11-23',
            'start_time' => '10:00',
        ], $overrides);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $appointment = Appointment::factory()->create();

        $this->get('/appointments')->assertRedirect('/login');
        $this->post('/appointments', [])->assertRedirect('/login');
        $this->put('/appointments/'.$appointment->id, [])->assertRedirect('/login');
    }

    public function test_the_week_shows_only_the_logged_in_staff_members_appointments(): void
    {
        $other = User::factory()->create();
        $mine = Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-25 09:30:00', 'ends_at' => '2026-11-25 10:00:00', 'duration_minutes' => 30]);
        Appointment::factory()->create(['user_id' => $other->id, 'starts_at' => '2026-11-25 09:30:00']);
        Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-12-02 09:30:00']);

        $this->actingAs($this->user)
            ->get('/appointments?date=2026-11-26')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('appointments/index')
                ->where('view', 'week')
                ->where('days.0', '2026-11-23')
                ->where('days.6', '2026-11-29')
                ->has('appointments', 1)
                ->where('appointments.0.id', $mine->id)
                ->where('appointments.0.date', '2026-11-25')
                ->where('appointments.0.start', 9 * 60 + 30)
                ->where('appointments.0.duration_minutes', 30)
                ->where('appointments.0.status', 'pending'));
    }

    public function test_the_day_view_shows_one_day(): void
    {
        Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-24 09:00:00']);
        Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-25 09:00:00']);

        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-24')
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'day')
                ->where('days', ['2026-11-24'])
                ->has('appointments', 1));
    }

    public function test_an_invalid_date_falls_back_to_today(): void
    {
        $this->actingAs($this->user)
            ->get('/appointments?date=2026-02-31')
            ->assertInertia(fn (Assert $page) => $page->where('date', now()->toDateString()));
    }

    public function test_overlapping_appointments_get_separate_lanes(): void
    {
        $first = Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-23 10:00:00', 'duration_minutes' => 60]);
        $second = Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-23 10:30:00', 'duration_minutes' => 60]);
        $later = Appointment::factory()->create(['user_id' => $this->user->id, 'starts_at' => '2026-11-23 14:00:00', 'duration_minutes' => 60]);

        $this->actingAs($this->user)
            ->get('/appointments?date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->where('appointments.0.id', $first->id)
                ->where('appointments.0.lane', 0)
                ->where('appointments.0.lanes', 2)
                ->where('appointments.1.id', $second->id)
                ->where('appointments.1.lane', 1)
                ->where('appointments.1.lanes', 2)
                ->where('appointments.2.id', $later->id)
                ->where('appointments.2.lanes', 1));
    }

    public function test_booking_belongs_to_the_logged_in_staff_member_and_starts_confirmed(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 45, 'price' => 25_500]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $appointment = Appointment::query()->sole();
        $this->assertSame($this->user->id, $appointment->user_id);
        $this->assertSame($client->id, $appointment->client_id);
        $this->assertSame($service->id, $appointment->service_id);
        $this->assertSame('confirmed', $appointment->status);
        $this->assertSame('2026-11-23 10:00:00', $appointment->starts_at->toDateTimeString());
        $this->assertSame('2026-11-23 10:45:00', $appointment->ends_at->toDateTimeString());
    }

    public function test_booking_stores_the_services_category_and_the_form_has_no_category_field(): void
    {
        $client = Client::factory()->create();
        $category = ServiceCategory::factory()->create();
        $other = ServiceCategory::factory()->create();
        $service = Service::factory()->create(['service_category_id' => $category->id]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['service_category_id' => $other->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($category->id, Appointment::query()->sole()->service_category_id);
    }

    public function test_changing_the_service_copies_the_new_services_category(): void
    {
        $old = Service::factory()->create();
        $new = Service::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'service_id' => $old->id]);
        $this->assertSame($old->service_category_id, $appointment->service_category_id);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, ['service_id' => $new->id, 'date' => '2026-11-23', 'start_time' => '10:00', 'duration_minutes' => '60', 'price' => '30'])
            ->assertSessionHasNoErrors();

        $this->assertSame($new->service_category_id, $appointment->fresh()->service_category_id);
    }

    public function test_changing_only_the_price_leaves_the_category_as_it_was(): void
    {
        $service = Service::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'service_id' => $service->id]);
        $kept = $appointment->service_category_id;
        $service->update(['service_category_id' => ServiceCategory::factory()->create()->id]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, ['service_id' => $service->id, 'date' => '2026-11-23', 'start_time' => '10:00', 'duration_minutes' => '60', 'price' => '55'])
            ->assertSessionHasNoErrors();

        $this->assertSame(55_000, $appointment->fresh()->price);
        $this->assertSame($kept, $appointment->fresh()->service_category_id);
    }

    public function test_changing_a_services_category_leaves_booked_appointments_on_their_old_category(): void
    {
        $service = Service::factory()->create();
        $this->actingAs($this->user)->post('/appointments', $this->booking(Client::factory()->create(), $service))->assertSessionHasNoErrors();
        $old = $service->service_category_id;
        $category = ServiceCategory::factory()->create();

        $this->actingAs($this->user)
            ->put('/services/'.$service->id, [
                'service_category_id' => $category->id,
                'name' => $service->name,
                'duration_minutes' => '60',
                'price' => '30',
                'uses_colour_formula' => false,
                'products' => [],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($category->id, $service->fresh()->service_category_id);
        $this->assertSame($old, Appointment::query()->sole()->service_category_id);
    }

    public function test_a_new_appointment_copies_the_service_price_and_duration_and_the_hourly_rate(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 45, 'price' => 25_500]);

        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $service))->assertSessionHasNoErrors();

        $appointment = Appointment::query()->sole();
        $this->assertSame(45, $appointment->duration_minutes);
        $this->assertSame(25_500, $appointment->price);
        $this->assertSame(12_000, $appointment->hourly_rate);
    }

    public function test_duration_and_price_can_be_changed_when_booking(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 45, 'price' => 25_500]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['duration_minutes' => '90', 'price' => '40,5']))
            ->assertSessionHasNoErrors();

        $appointment = Appointment::query()->sole();
        $this->assertSame(90, $appointment->duration_minutes);
        $this->assertSame(40_500, $appointment->price);
        $this->assertSame('2026-11-23 11:30:00', $appointment->ends_at->toDateTimeString());
    }

    public function test_later_service_or_hourly_rate_changes_do_not_alter_an_appointment(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 45, 'price' => 25_500]);
        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $service))->assertSessionHasNoErrors();

        $service->update(['duration_minutes' => 120, 'price' => 99_000]);
        Setting::current()->update(['hourly_rate' => 50_000]);

        $appointment = Appointment::query()->sole();
        $this->assertSame(45, $appointment->duration_minutes);
        $this->assertSame(25_500, $appointment->price);
        $this->assertSame(12_000, $appointment->hourly_rate);
    }

    public function test_a_service_that_uses_a_colour_formula_starts_with_the_client_colour_formula(): void
    {
        $client = Client::factory()->create();
        $client->forceFill(['colour_formula' => '6.1 + 20vol'])->save();
        $colour = Service::factory()->create(['uses_colour_formula' => true]);
        $cut = Service::factory()->create(['uses_colour_formula' => false]);

        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $colour))->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $cut, ['start_time' => '12:00']))->assertSessionHasNoErrors();

        $this->assertSame('6.1 + 20vol', Appointment::query()->where('service_id', $colour->id)->sole()->colour_formula);
        $this->assertNull(Appointment::query()->where('service_id', $cut->id)->sole()->colour_formula);
    }

    public function test_a_new_client_can_be_created_in_the_booking(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post('/appointments', [
                'new_client_name' => '  Ana Nova ',
                'new_client_phone' => '911222333',
                'service_id' => $service->id,
                'date' => '2026-11-23',
                'start_time' => '10:00',
            ])
            ->assertSessionHasNoErrors();

        $client = Client::query()->sole();
        $this->assertSame('Ana Nova', $client->name);
        $this->assertSame('911222333', $client->phone);
        $this->assertSame($client->id, Appointment::query()->sole()->client_id);
    }

    public function test_a_new_client_whose_name_matches_an_existing_one_is_created_again(): void
    {
        $existing = Client::factory()->create(['name' => 'Ana Nova', 'phone' => '911222333']);
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post('/appointments', [
                'new_client_name' => 'Ana Nova',
                'new_client_phone' => '966000111',
                'service_id' => $service->id,
                'date' => '2026-11-23',
                'start_time' => '10:00',
            ])
            ->assertSessionHasNoErrors();

        $created = Client::query()->whereKeyNot($existing->id)->sole();
        $this->assertSame('Ana Nova', $created->name);
        $this->assertSame('966000111', $created->phone);
        $this->assertSame($created->id, Appointment::query()->sole()->client_id);
    }

    public function test_a_new_client_whose_phone_matches_an_existing_one_is_created_again(): void
    {
        $existing = Client::factory()->create(['name' => 'Bia Antiga', 'phone' => '911 222 333']);
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post('/appointments', [
                'new_client_name' => 'Carla Nova',
                'new_client_phone' => '911222333',
                'service_id' => $service->id,
                'date' => '2026-11-23',
                'start_time' => '10:00',
            ])
            ->assertSessionHasNoErrors();

        $created = Client::query()->whereKeyNot($existing->id)->sole();
        $this->assertSame('Carla Nova', $created->name);
        $this->assertSame($created->id, Appointment::query()->sole()->client_id);
    }

    public function test_a_booking_needs_a_client(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post('/appointments', ['service_id' => $service->id, 'date' => '2026-11-23', 'start_time' => '10:00'])
            ->assertSessionHasErrors(['client_id', 'new_client_name']);

        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_a_failed_booking_does_not_leave_a_new_client_behind(): void
    {
        $this->actingAs($this->user)
            ->post('/appointments', ['new_client_name' => 'Ana', 'service_id' => 999, 'date' => '2026-11-23', 'start_time' => '10:00'])
            ->assertSessionHasErrors('service_id');

        $this->assertSame(0, Client::query()->count());
    }

    public function test_the_chained_booking_starts_when_the_previous_one_ends(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 45]);
        $next = Service::factory()->create(['duration_minutes' => 30]);

        $response = $this->actingAs($this->user)->post('/appointments', [
            'new_client_name' => 'Ana',
            'service_id' => $service->id,
            'date' => '2026-11-23',
            'start_time' => '10:00',
        ]);

        $response->assertSessionHas('booked', [
            'client_id' => Client::query()->sole()->id,
            'date' => '2026-11-23',
            'start_time' => '10:45',
        ]);

        $booked = session('booked');
        $this->actingAs($this->user)
            ->post('/appointments', $this->booking(Client::query()->sole(), $next, ['date' => $booked['date'], 'start_time' => $booked['start_time']]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Client::query()->count());
        $second = Appointment::query()->where('service_id', $next->id)->sole();
        $this->assertSame('2026-11-23 10:45:00', $second->starts_at->toDateTimeString());
        $this->assertSame('2026-11-23 11:15:00', $second->ends_at->toDateTimeString());
    }

    public function test_overlapping_appointments_are_allowed(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create();

        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $service))->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $service, ['start_time' => '10:30']))->assertSessionHasNoErrors();

        $this->assertSame(2, Appointment::query()->count());
    }

    public function test_validation_rejects_bad_bookings(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $archived = Service::factory()->create();
        $archived->delete();
        $gone = Client::factory()->create();
        $gone->delete();

        $post = fn (array $overrides) => $this->actingAs($this->user)->post('/appointments', $this->booking($client, $service, $overrides));

        $post(['service_id' => $archived->id])->assertSessionHasErrors('service_id');
        $post(['client_id' => $gone->id])->assertSessionHasErrors('client_id');
        $post(['date' => 'amanhã'])->assertSessionHasErrors('date');
        $post(['start_time' => '4:59'])->assertSessionHasErrors('start_time');
        $post(['start_time' => '23:30'])->assertSessionHasErrors('duration_minutes');
        $post(['duration_minutes' => '0'])->assertSessionHasErrors('duration_minutes');
        $post(['price' => 'barato'])->assertSessionHasErrors('price');

        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_an_appointment_may_start_at_four_in_the_morning_or_at_midnight(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60]);

        foreach (['04:00', '00:00'] as $time) {
            $this->actingAs($this->user)
                ->post('/appointments', $this->booking($client, $service, ['start_time' => $time]))
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(
            ['2026-11-23 00:00:00', '2026-11-23 04:00:00'],
            Appointment::query()->orderBy('starts_at')->pluck('starts_at')->map->toDateTimeString()->all(),
        );
    }

    public function test_an_early_appointment_shows_in_the_agenda_and_the_day_starts_at_or_before_it(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['start_time' => '04:00']))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->has('appointments', 1)
                ->where('grid_start', 4 * 60));
    }

    public function test_an_appointment_that_would_end_after_midnight_is_refused(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['start_time' => '23:30']))
            ->assertSessionHasErrors(['duration_minutes' => 'A marcação tem de terminar até às 24:00.']);

        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_the_default_start_time_is_morning_opening_and_follows_a_change(): void
    {
        $this->actingAs($this->user)
            ->get('/appointments')
            ->assertInertia(fn (Assert $page) => $page->where('default_start_time', '09:00'));

        Setting::current()->update(['opening_time' => '08:30']);

        $this->actingAs($this->user)
            ->get('/appointments')
            ->assertInertia(fn (Assert $page) => $page->where('default_start_time', '08:30'));
    }

    public function test_an_appointment_may_end_exactly_at_midnight(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['start_time' => '23:00']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-24 00:00:00', Appointment::query()->sole()->ends_at->toDateTimeString());
    }

    public function test_an_appointment_ending_at_midnight_offers_no_chained_booking(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create(['duration_minutes' => 60]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['start_time' => '23:00']))
            ->assertSessionMissing('booked');
    }

    public function test_a_blank_colour_formula_in_the_booking_still_starts_with_the_client_one(): void
    {
        $client = Client::factory()->create();
        $client->forceFill(['colour_formula' => '7 + 30vol'])->save();
        $colour = Service::factory()->create(['uses_colour_formula' => true]);

        $this->actingAs($this->user)->post('/appointments', $this->booking($client, $colour, ['colour_formula' => '']))->assertSessionHasNoErrors();

        $this->assertSame('7 + 30vol', Appointment::query()->sole()->colour_formula);
    }

    public function test_the_modal_data_includes_the_details_and_a_staff_member_can_edit_them(): void
    {
        $service = Service::factory()->create();
        $other = Service::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'service_id' => $service->id, 'price' => 30_000, 'hourly_rate' => 10_000]);

        $this->actingAs($this->user)
            ->get('/appointments?date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->where('appointments.0.client_id', $appointment->client_id)
                ->where('appointments.0.client_name', $appointment->client->name)
                ->where('appointments.0.service_name', $service->name)
                ->where('appointments.0.time', '10:00')
                ->where('appointments.0.price', '30,00'));

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, [
                'service_id' => $other->id,
                'date' => '2026-11-24',
                'start_time' => '14:15',
                'duration_minutes' => '30',
                'price' => '45',
                'colour_formula' => 'Fórmula nova',
                'notes' => 'Trazer toalha',
            ])
            ->assertSessionHasNoErrors();

        $appointment->refresh();
        $this->assertSame($other->id, $appointment->service_id);
        $this->assertSame('2026-11-24 14:15:00', $appointment->starts_at->toDateTimeString());
        $this->assertSame('2026-11-24 14:45:00', $appointment->ends_at->toDateTimeString());
        $this->assertSame(30, $appointment->duration_minutes);
        $this->assertSame(45_000, $appointment->price);
        $this->assertSame(10_000, $appointment->hourly_rate);
        $this->assertSame('Fórmula nova', $appointment->colour_formula);
        $this->assertSame('Trazer toalha', $appointment->notes);
        $this->assertSame('pending', $appointment->status);
    }

    public function test_the_service_list_carries_each_services_category_name_and_leaves_out_archived_services(): void
    {
        $cuts = ServiceCategory::factory()->create(['name' => 'Cortes']);
        $colours = ServiceCategory::factory()->create(['name' => 'Cores']);
        $trim = Service::factory()->create(['name' => 'Aparar', 'service_category_id' => $cuts->id]);
        $dye = Service::factory()->create(['name' => 'Coloração', 'service_category_id' => $colours->id]);
        Service::factory()->create(['name' => 'Antigo', 'service_category_id' => $cuts->id])->delete();
        // A Service in an archived category stays bookable, with its category name.
        $old = ServiceCategory::factory()->create(['name' => 'Velhos']);
        $kept = Service::factory()->create(['name' => 'Brushing', 'service_category_id' => $old->id]);
        $old->delete();

        $this->actingAs($this->user)
            ->get('/appointments?date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 3)
                ->where('services.0.id', $trim->id)
                ->where('services.0.category_name', 'Cortes')
                ->where('services.1.id', $kept->id)
                ->where('services.1.category_name', 'Velhos')
                ->where('services.2.id', $dye->id)
                ->where('services.2.category_name', 'Cores'));
    }

    public function test_the_service_list_loads_the_category_names_without_a_query_per_service(): void
    {
        Service::factory()->count(5)->create();

        DB::enableQueryLog();
        $this->actingAs($this->user)->get('/appointments?date=2026-11-23')->assertOk();
        $queries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "service_categories"'));
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
    }

    public function test_an_appointment_row_carries_the_category_it_was_booked_with(): void
    {
        $booked = ServiceCategory::factory()->create(['name' => 'Cortes']);
        $service = Service::factory()->create(['service_category_id' => $booked->id]);
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'service_id' => $service->id]);
        // The Service moves to another category and is archived; the Appointment keeps what it was booked with.
        $service->update(['service_category_id' => ServiceCategory::factory()->create(['name' => 'Cores'])->id]);
        $service->delete();

        $this->actingAs($this->user)
            ->get('/appointments?date=2026-11-23')
            ->assertInertia(fn (Assert $page) => $page
                ->where('appointments.0.id', $appointment->id)
                ->where('appointments.0.service_category_name', 'Cortes'));
    }

    public function test_editing_validates_and_cannot_change_the_client(): void
    {
        $service = Service::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'service_id' => $service->id]);
        $input = ['service_id' => $service->id, 'date' => '2026-11-23', 'start_time' => '10:00', 'duration_minutes' => '60', 'price' => '30'];

        $this->actingAs($this->user)->put('/appointments/'.$appointment->id, [...$input, 'duration_minutes' => ''])->assertSessionHasErrors('duration_minutes');
        $this->actingAs($this->user)->put('/appointments/'.$appointment->id, [...$input, 'price' => ''])->assertSessionHasErrors('price');
        $this->actingAs($this->user)->put('/appointments/'.$appointment->id, [...$input, 'client_id' => Client::factory()->create()->id])->assertSessionHasErrors('client_id');
    }

    public function test_an_appointment_keeps_its_archived_service_when_edited(): void
    {
        $service = Service::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'service_id' => $service->id]);
        $service->delete();

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, ['service_id' => $service->id, 'date' => '2026-11-23', 'start_time' => '10:00', 'duration_minutes' => '60', 'price' => '30', 'notes' => 'ok'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ok', $appointment->fresh()->notes);
    }

    public function test_another_staff_members_appointment_cannot_be_edited(): void
    {
        $appointment = Appointment::factory()->create(['user_id' => User::factory()->create()->id, 'notes' => 'original']);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, ['service_id' => $appointment->service_id, 'date' => '2026-11-23', 'start_time' => '10:00', 'duration_minutes' => '60', 'price' => '30', 'notes' => 'alterado'])
            ->assertNotFound();

        $this->assertSame('original', $appointment->fresh()->notes);
    }

    /**
     * The fields the edit form sends for an Appointment, so a test changes only what it names.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function editing(Appointment $appointment, array $overrides = []): array
    {
        return array_merge([
            'service_id' => $appointment->service_id,
            'date' => $appointment->starts_at->toDateString(),
            'start_time' => $appointment->starts_at->format('H:i'),
            'duration_minutes' => (string) $appointment->duration_minutes,
            'colour_formula' => '',
            'notes' => '',
        ], $overrides);
    }

    public function test_an_edit_saves_the_price_and_duration_moves_the_end_and_keeps_the_start(): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-23 10:00:00',
            'ends_at' => '2026-11-23 10:45:00',
            'price' => 25_500,
            'duration_minutes' => 45,
            'hourly_rate' => 10_000,
        ]);

        $clientId = $appointment->client_id;

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['duration_minutes' => '90', 'price' => '40,5']))
            ->assertSessionHasNoErrors();

        $appointment->refresh();
        $this->assertSame($clientId, $appointment->client_id);
        $this->assertSame($this->user->id, $appointment->user_id);
        $this->assertSame(90, $appointment->duration_minutes);
        $this->assertSame(40_500, $appointment->price);
        $this->assertSame('2026-11-23 10:00:00', $appointment->starts_at->toDateTimeString());
        $this->assertSame('2026-11-23 11:30:00', $appointment->ends_at->toDateTimeString());
        $this->assertSame(10_000, $appointment->hourly_rate);
    }

    public function test_a_save_that_keeps_the_stored_price_and_duration_keeps_them_though_the_service_has_changed(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 45, 'price' => 25_500]);
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'service_id' => $service->id,
            'starts_at' => '2026-11-23 10:00:00',
            'ends_at' => '2026-11-23 11:00:00',
            'price' => 30_000,
            'duration_minutes' => 60,
        ]);
        $service->update(['duration_minutes' => 120, 'price' => 99_000]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['price' => '30,00', 'duration_minutes' => '60', 'notes' => 'Trazer toalha']))
            ->assertSessionHasNoErrors();

        $appointment->refresh();
        $this->assertSame(60, $appointment->duration_minutes);
        $this->assertSame(30_000, $appointment->price);
        $this->assertSame('2026-11-23 11:00:00', $appointment->ends_at->toDateTimeString());
        $this->assertSame('Trazer toalha', $appointment->notes);
    }

    /** @return array<string, array{string}> */
    public static function everyStatus(): array
    {
        return [
            'pending' => ['pending'],
            'confirmed' => ['confirmed'],
            'completed' => ['completed'],
            'cancelled' => ['cancelled'],
            'no show' => ['no_show'],
        ];
    }

    #[DataProvider('everyStatus')]
    public function test_an_edit_saves_the_price_and_duration_whatever_the_status(string $status): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'status' => $status,
            'starts_at' => '2026-11-23 10:00:00',
            'ends_at' => '2026-11-23 11:00:00',
            'price' => 30_000,
            'duration_minutes' => 60,
        ]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['duration_minutes' => '30', 'price' => '12,50']))
            ->assertSessionHasNoErrors();

        $appointment->refresh();
        $this->assertSame($status, $appointment->status);
        $this->assertSame(30, $appointment->duration_minutes);
        $this->assertSame(12_500, $appointment->price);
        $this->assertSame('2026-11-23 10:30:00', $appointment->ends_at->toDateTimeString());
    }

    public function test_an_edit_may_end_exactly_at_midnight(): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-23 23:00:00',
            'ends_at' => '2026-11-23 23:30:00',
            'duration_minutes' => 30,
        ]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['duration_minutes' => '60', 'price' => '30']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-24 00:00:00', $appointment->refresh()->ends_at->toDateTimeString());
    }

    public function test_an_edit_answers_with_the_booked_information_when_it_ends_the_same_day(): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-23 10:00:00',
            'ends_at' => '2026-11-23 10:45:00',
            'duration_minutes' => 45,
        ]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['duration_minutes' => '60', 'price' => '30']))
            ->assertSessionHas('booked', [
                'client_id' => $appointment->client_id,
                'date' => '2026-11-23',
                'start_time' => '11:00',
            ]);
    }

    #[DataProvider('everyStatus')]
    public function test_an_edit_that_starts_a_chain_keeps_its_status_and_offers_the_next_appointment(string $status): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'status' => $status,
            'starts_at' => '2026-11-23 10:00:00',
            'ends_at' => '2026-11-23 11:00:00',
            'duration_minutes' => 60,
        ]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['price' => '30', 'notes' => 'Nota alterada']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('booked', [
                'client_id' => $appointment->client_id,
                'date' => '2026-11-23',
                'start_time' => '11:00',
            ]);

        $appointment->refresh();
        $this->assertSame($status, $appointment->status);
        $this->assertSame('Nota alterada', $appointment->notes);
    }

    public function test_an_edit_ending_at_midnight_answers_with_no_booked_information(): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-23 23:00:00',
            'ends_at' => '2026-11-23 23:30:00',
            'duration_minutes' => 30,
        ]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['duration_minutes' => '60', 'price' => '30']))
            ->assertSessionMissing('booked');
    }

    public function test_an_edit_that_ends_after_midnight_is_rejected_and_nothing_is_saved(): void
    {
        $appointment = Appointment::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2026-11-23 23:00:00',
            'ends_at' => '2026-11-23 23:45:00',
            'price' => 25_500,
            'duration_minutes' => 45,
            'notes' => 'original',
        ]);

        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, $this->editing($appointment, ['duration_minutes' => '90', 'price' => '40,50', 'notes' => 'alterado']))
            ->assertSessionHasErrors(['duration_minutes' => 'A marcação tem de terminar até às 24:00.']);

        $appointment->refresh();
        $this->assertSame(45, $appointment->duration_minutes);
        $this->assertSame(25_500, $appointment->price);
        $this->assertSame('2026-11-23 23:45:00', $appointment->ends_at->toDateTimeString());
        $this->assertSame('original', $appointment->notes);
    }

    /** @return array<string, array{string}> */
    public static function invalidMoney(): array
    {
        return [
            'text' => ['abc'],
            'negative' => ['-5'],
            'too many decimals' => ['1,2345'],
            'too many digits' => ['12345678'],
            'thousands separator' => ['1.000,50'],
        ];
    }

    #[DataProvider('invalidMoney')]
    public function test_an_invalid_price_is_rejected_when_booking_and_editing(string $price): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $this->user->id, 'price' => 10_000]);

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['price' => $price]))
            ->assertSessionHasErrors('price');
        $this->actingAs($this->user)
            ->put('/appointments/'.$appointment->id, ['service_id' => $appointment->service_id, 'date' => '2026-11-23', 'start_time' => '10:00', 'duration_minutes' => '60', 'price' => $price])
            ->assertSessionHasErrors('price');

        $this->assertSame(0, Appointment::query()->where('id', '!=', $appointment->id)->count());
        $this->assertSame(10_000, $appointment->fresh()->price);
    }

    public function test_booking_text_is_trimmed_and_blank_text_is_stored_as_null(): void
    {
        $client = Client::factory()->create();
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post('/appointments', $this->booking($client, $service, ['notes' => '   ', 'colour_formula' => '  6.1 + 20vol  ']))
            ->assertSessionHasNoErrors();

        $appointment = Appointment::query()->sole();
        $this->assertNull($appointment->notes);
        $this->assertSame('6.1 + 20vol', $appointment->colour_formula);
    }

    public function test_sidebar_links_to_the_appointments_page(): void
    {
        $this->assertStringContainsString("url: '/appointments'", file_get_contents(resource_path('js/components/app-sidebar.tsx')));
    }

    public function test_the_create_dialog_says_a_new_booking_is_confirmed_on_save(): void
    {
        $this->assertStringContainsString('Fica confirmada ao guardar.', file_get_contents(resource_path('js/components/appointments/appointment-dialog.tsx')));
    }

    public function test_the_create_dialog_shows_its_helper_text_on_screen_and_the_edit_dialog_does_not(): void
    {
        $this->assertStringContainsString('showDescription={!appointment}', file_get_contents(resource_path('js/components/appointments/appointment-dialog.tsx')));
    }

    public function test_the_routes_sit_under_the_appointments_address(): void
    {
        $this->assertSame('/appointments', route('appointments.index', absolute: false));
        $this->assertSame('/appointments/7/status', route('appointments.status', 7, absolute: false));
        $this->assertSame('/appointments/7/payments', route('appointments.payments.store', 7, absolute: false));
        $this->assertSame('/appointments/time-blocks', route('appointments.time-blocks.store', absolute: false));
    }

    public function test_the_old_agenda_addresses_no_longer_resolve(): void
    {
        $appointment = Appointment::factory()->create();

        $this->actingAs($this->user)->get('/agenda')->assertNotFound();
        $this->actingAs($this->user)->post('/agenda', [])->assertNotFound();
        $this->actingAs($this->user)->post('/agenda/'.$appointment->id.'/estado', [])->assertNotFound();
        $this->actingAs($this->user)->post('/agenda/bloqueios', [])->assertNotFound();
    }
}
