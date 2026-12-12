<?php

namespace Tests\Feature\Browser;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\TestingLoginSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Browser\CreatesAppointments;
use Tests\TestCase;

/** The helper the browser tests use to create their own Appointments. */
class CreatesAppointmentsTest extends TestCase
{
    use CreatesAppointments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TestingLoginSeeder::class);
    }

    public function test_it_creates_appointments_today_for_the_signed_in_staff_with_the_chosen_statuses(): void
    {
        $created = $this->appointmentsToday([AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Completed]);

        $this->assertCount(3, $created);

        foreach ($created as $appointment) {
            $this->assertSame($this->signedInStaff()->id, $appointment->user_id);
            $this->assertTrue($appointment->starts_at->isToday());
        }

        $this->assertSame(
            ['pending', 'confirmed', 'completed'],
            Appointment::orderBy('id')->pluck('status')->all(),
        );
    }

    public function test_it_creates_an_appointment_on_another_day_and_for_another_staff_member(): void
    {
        $tomorrow = $this->appointmentOn(Carbon::tomorrow());
        $other = $this->appointmentOn(Carbon::today(), AppointmentStatus::Confirmed, $this->anotherStaff());

        $this->assertTrue($tomorrow->starts_at->isTomorrow());
        $this->assertSame($this->signedInStaff()->id, $tomorrow->user_id);
        $this->assertNotSame($this->signedInStaff()->id, $other->user_id);
        $this->assertTrue($other->starts_at->isToday());
    }

    public function test_appointments_on_the_same_day_do_not_overlap(): void
    {
        [$first, $second] = $this->appointmentsToday([AppointmentStatus::Pending, AppointmentStatus::Pending]);

        $this->assertTrue($first->ends_at->lte($second->starts_at));
    }

    public function test_it_removes_what_it_created_and_leaves_the_seeded_login(): void
    {
        $this->appointmentsToday([AppointmentStatus::Pending]);
        $this->appointmentOn(Carbon::today(), AppointmentStatus::Pending, $this->anotherStaff());

        $this->deleteCreatedAppointments();

        $this->assertSame(0, Appointment::withTrashed()->count());
        $this->assertSame(0, Client::withTrashed()->count());
        $this->assertSame(0, Service::withTrashed()->count());
        $this->assertSame(['test@example.com'], User::pluck('email')->all());
    }

    public function test_it_removes_the_suppliers_it_created(): void
    {
        $this->supplierCreated();
        $this->supplierCreated();

        $this->assertSame(2, Supplier::count());

        $this->deleteCreatedAppointments();

        $this->assertSame(0, Supplier::withTrashed()->count());
    }
}
