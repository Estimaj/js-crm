<?php

namespace Tests\Browser;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Dusk\Browser;

/**
 * Lets a browser test create the records it needs (Appointments, Services,
 * Service categories, Products, Suppliers and Clients), with the existing
 * factories, instead of relying on seeded data. Everything created here is
 * removed after the test, so the seeded database is left as it was found. It
 * also holds the script that checks an open select list is as wide as its field.
 *
 * Appointments belong to the signed-in Staff member (the seeded testing
 * login) unless a Staff member is passed. Each one gets its own Client and
 * Service and its own hour of the day, so none overlap.
 */
trait CreatesAppointments
{
    /** @var list<Appointment> */
    private array $createdAppointments = [];

    /** @var list<User> */
    private array $createdStaff = [];

    /** @var list<Service> */
    private array $createdServices = [];

    /** @var list<ServiceCategory> */
    private array $createdCategories = [];

    /** @var list<Client> */
    private array $createdClients = [];

    /** @var list<Product> */
    private array $createdProducts = [];

    /** @var list<Supplier> */
    private array $createdSuppliers = [];

    /** The Staff member the browser signs in as: the seeded testing login. */
    protected function signedInStaff(): User
    {
        return User::where('email', 'test@example.com')->firstOrFail();
    }

    /** Another Staff member, removed after the test. */
    protected function anotherStaff(): User
    {
        return $this->createdStaff[] = User::factory()->create();
    }

    /**
     * One Appointment today for each status given, for the signed-in Staff member unless one is passed.
     *
     * @param  list<AppointmentStatus>  $statuses
     * @return list<Appointment>
     */
    protected function appointmentsToday(array $statuses, ?User $staff = null): array
    {
        return array_map(
            fn (AppointmentStatus $status) => $this->appointmentOn(Carbon::today(), $status, $staff),
            $statuses,
        );
    }

    /** A Service the test needs, removed after the test. */
    protected function serviceCreated(array $attributes = []): Service
    {
        return $this->createdServices[] = Service::factory()->create($attributes);
    }

    /** A Service category the test needs, removed after the test and after the Services in it. */
    protected function serviceCategoryCreated(array $attributes = []): ServiceCategory
    {
        return $this->createdCategories[] = ServiceCategory::factory()->create($attributes);
    }

    /** A Product the test needs, removed after the test. */
    protected function productCreated(array $attributes = []): Product
    {
        return $this->createdProducts[] = Product::factory()->create($attributes);
    }

    /** A Supplier the test needs, removed after the test. */
    protected function supplierCreated(array $attributes = []): Supplier
    {
        return $this->createdSuppliers[] = Supplier::factory()->create($attributes);
    }

    /** A Client the test needs, removed after the test. */
    protected function clientCreated(array $attributes = []): Client
    {
        return $this->createdClients[] = Client::factory()->create($attributes);
    }

    /** An Appointment the app stored during the test, which is removed after the test with the ones the test created. */
    protected function appointmentKept(Appointment $appointment): Appointment
    {
        return $this->createdAppointments[] = $appointment;
    }

    /** Opens the Serviço list, searches for the Service by its name and picks the row the search rests on. */
    protected function pickService(Browser $browser, string $name): void
    {
        $browser->click('#service')
            ->waitFor('input[cmdk-input]')
            ->type('input[cmdk-input]', $name)
            ->waitForTextIn('[cmdk-item][aria-selected="true"]', $name)
            ->keys('input[cmdk-input]', '{enter}')
            ->waitUntilMissing('input[cmdk-input]')
            ->assertSeeIn('#service', $name);
    }

    /** A script that is true when the open searchable-select list is as wide as the field it belongs to. */
    protected function listAsWideAsField(string $field): string
    {
        return "Math.abs(document.querySelector('[cmdk-root]').closest('[data-radix-popper-content-wrapper]').getBoundingClientRect().width - document.querySelector('{$field}').getBoundingClientRect().width) < 2";
    }

    /** One Appointment on the given day, for the signed-in Staff member unless one is passed, on the Service given or a new one. */
    protected function appointmentOn(Carbon $day, AppointmentStatus $status = AppointmentStatus::Pending, ?User $staff = null, ?Service $service = null): Appointment
    {
        $staff ??= $this->signedInStaff();
        $start = $day->copy()->startOfDay()->setHour(8 + $this->hoursBooked($day, $staff));

        $appointment = Appointment::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'user_id' => $staff->id,
            'service_id' => ($service ?? Service::factory()->create())->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'status' => $status->value,
        ]);

        return $this->createdAppointments[] = $appointment;
    }

    /** An Appointment the browser itself saved, so it is removed after the test like the ones the helper makes. */
    protected function trackAppointment(Appointment $appointment): Appointment
    {
        return $this->createdAppointments[] = $appointment;
    }

    /** Removes what this test created: its Appointments, their Clients and Services, the Clients and Services it made on its own, and extra Staff. DuskTestCase calls it before the app shuts down. */
    protected function deleteCreatedAppointments(): void
    {
        // Every Appointment goes first: one Client can hold several of them, and it cannot be removed while any is left.
        foreach ($this->createdAppointments as $appointment) {
            $appointment->forceDelete();
        }

        foreach ($this->createdAppointments as $appointment) {
            Client::withTrashed()->whereKey($appointment->client_id)->forceDelete();
            Service::withTrashed()->whereKey($appointment->service_id)->forceDelete();
        }

        foreach ($this->createdClients as $client) {
            $client->forceDelete();
        }

        foreach ($this->createdServices as $service) {
            $service->forceDelete();
        }

        foreach ($this->createdCategories as $category) {
            $category->forceDelete();
        }

        foreach ($this->createdProducts as $product) {
            $product->forceDelete();
        }

        foreach ($this->createdSuppliers as $supplier) {
            $supplier->forceDelete();
        }

        foreach ($this->createdStaff as $staff) {
            $staff->delete();
        }

        $this->createdAppointments = [];
        $this->createdCategories = [];
        $this->createdClients = [];
        $this->createdProducts = [];
        $this->createdServices = [];
        $this->createdStaff = [];
        $this->createdSuppliers = [];
    }

    /** How many of this test's Appointments the Staff member already has on that day. */
    private function hoursBooked(Carbon $day, User $staff): int
    {
        return count(array_filter(
            $this->createdAppointments,
            fn (Appointment $a) => $a->user_id === $staff->id && $a->starts_at->isSameDay($day),
        ));
    }
}
