<?php

namespace Tests\Browser;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

/**
 * "+ Adicionar serviço" in the edit dialog of any Appointment saves
 * that Appointment, whether or not it was changed, and turns the dialog into the
 * new-Appointment form for the same Client, on the same date, starting when the edited
 * Appointment ends. Saving it stores a second, Confirmed Appointment with the chosen
 * Service's price and duration, with no warning when it overlaps another Appointment.
 * The new form offers the button again to chain a third Service, and "Guardar" on it closes
 * the dialog. A chain that would end on a later day than it starts closes the dialog and
 * opens no form, and one that would run past 24:00 is refused with a message under the
 * duration and nothing stored. When the edited Appointment fails validation, the dialog
 * stays on it with its errors, no new-Appointment form opens and nothing new is stored.
 * The button is on every status. A chain started from a Completed, Cancelled or No-show
 * Appointment saves that Appointment's fields and leaves its status as it was, and the
 * new Appointment is Confirmed.
 */
class AppointmentAddServiceFromEditTest extends DuskTestCase
{
    public function test_a_second_service_is_added_after_editing_a_pending_appointment(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 30, 'price' => 18_500]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Pending);

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked) {
            $this->openEditDialog($browser, $client)
                ->type('#notes', 'Nota alterada')
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitFor('#client')
                // The new-Appointment form: same Client and date, starting when the edited Appointment ends (08:00 for an hour).
                ->waitUntil("document.getElementById('start_time').value === '09:00'")
                ->assertSeeIn('#client', $client)
                ->assertInputValue('#date', Carbon::today()->toDateString())
                ->assertSee('Marcar serviço');

            // The Service starts blank, so price and duration do too.
            $this->assertSame('', $browser->value('#duration_minutes'));
            $this->assertSame('', $browser->value('#price'));

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '30'")
                ->assertInputValue('#price', '18,50')
                ->press('Guardar')
                ->waitUntilMissing('[role="dialog"]');

            // The change made to the edited Appointment was stored before the new form opened.
            $this->assertSame('Nota alterada', $appointment->refresh()->notes);
            $this->assertSame(AppointmentStatus::Pending->value, $appointment->status);

            $second = $this->secondAppointment($appointment);
            $this->assertSame(AppointmentStatus::Confirmed->value, $second->status);
            $this->assertSame($picked->id, $second->service_id);
            $this->assertSame(30, $second->duration_minutes);
            $this->assertSame(18_500, $second->price);
            $this->assertSame($appointment->ends_at->toDateTimeString(), $second->starts_at->toDateTimeString());
            $this->assertSame($appointment->user_id, $second->user_id);
        });
    }

    public function test_a_second_service_is_added_from_a_confirmed_appointment_with_no_changes(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 45, 'price' => 22_000]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);
        $notes = $appointment->notes;

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked, $notes) {
            $this->openEditDialog($browser, $client)
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitUntil("document.getElementById('start_time').value === '09:00'")
                ->assertSeeIn('#client', $client);

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '45'")
                ->press('Guardar')
                ->waitUntilMissing('[role="dialog"]');

            $this->assertSame($notes, $appointment->refresh()->notes);
            $this->assertSame(AppointmentStatus::Confirmed->value, $appointment->status);

            $second = $this->secondAppointment($appointment);
            $this->assertSame($appointment->client_id, $second->client_id);
            $this->assertSame('09:00', $second->starts_at->format('H:i'));
            $this->assertSame('09:45', $second->ends_at->format('H:i'));
            $this->assertSame(22_000, $second->price);
        });
    }

    /** @return array<string, array{0: AppointmentStatus}> */
    public static function statusesOtherThanPendingAndConfirmed(): array
    {
        return [
            'completed' => [AppointmentStatus::Completed],
            'cancelled' => [AppointmentStatus::Cancelled],
            'no-show' => [AppointmentStatus::NoShow],
        ];
    }

    #[DataProvider('statusesOtherThanPendingAndConfirmed')]
    public function test_a_chain_keeps_the_status_of_the_appointment_it_starts_from(AppointmentStatus $status): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 30, 'price' => 18_500]);
        [$appointment, $client] = $this->openedAppointment($status);

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked, $status) {
            $this->openEditDialog($browser, $client)
                // The button is there on this status, and a change made before pressing it is saved as "Guardar" saves it.
                ->assertPresent('//button[contains(., "+ Adicionar serviço")]')
                ->type('#notes', 'Nota alterada')
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitUntil("document.getElementById('start_time').value === '09:00'")
                ->assertSeeIn('#client', $client)
                ->assertSee('Marcar serviço');

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '30'")
                ->press('Guardar')
                ->waitUntilMissing('[role="dialog"]');

            $appointment->refresh();
            $this->assertSame($status->value, $appointment->status);
            $this->assertSame('Nota alterada', $appointment->notes);

            $second = $this->secondAppointment($appointment);
            $this->assertSame(AppointmentStatus::Confirmed->value, $second->status);
            $this->assertSame($picked->id, $second->service_id);
            $this->assertSame('09:00', $second->starts_at->format('H:i'));
        });
    }

    public function test_the_new_appointment_saves_with_no_warning_when_it_overlaps_another(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 30, 'price' => 18_500]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked) {
            $this->openEditDialog($browser, $client)
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitUntil("document.getElementById('start_time').value === '09:00'");

            $this->pickService($browser, $picked->name);

            // Staff move the start back into the edited Appointment's hour.
            $browser->waitUntil("document.getElementById('duration_minutes').value === '30'")
                ->type('#start_time', '0830AM')
                ->assertInputValue('#start_time', '08:30')
                ->press('Guardar')
                ->waitUntilMissing('[role="dialog"]')
                ->assertDontSee('sobrepõe')
                ->assertDontSee('conflito');

            $second = $this->secondAppointment($appointment);
            $this->assertSame('08:30', $second->starts_at->format('H:i'));
            $this->assertSame('09:00', $second->ends_at->format('H:i'));
        });
    }

    public function test_the_new_appointment_opens_when_the_edit_moves_the_appointment_off_the_shown_day(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 30, 'price' => 18_500]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);
        $tomorrow = Carbon::tomorrow();

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked, $tomorrow) {
            $this->openEditDialog($browser, $client)
                // Headless Chrome reads a date input in the US order: month, day, year.
                ->type('#date', $tomorrow->format('mdY'))
                ->assertInputValue('#date', $tomorrow->toDateString())
                ->click('//button[contains(., "+ Adicionar serviço")]')
                // The day being shown no longer lists the Appointment, yet the form for the next one opens, on the new date.
                ->waitUntil("document.getElementById('start_time').value === '09:00'")
                ->assertSeeIn('#client', $client)
                ->assertInputValue('#date', $tomorrow->toDateString());

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '30'")
                ->press('Guardar')
                ->waitUntilMissing('[role="dialog"]');

            $this->assertSame($tomorrow->toDateString(), $appointment->refresh()->starts_at->toDateString());

            $second = $this->secondAppointment($appointment);
            $this->assertSame($tomorrow->toDateString(), $second->starts_at->toDateString());
            $this->assertSame('09:00', $second->starts_at->format('H:i'));
        });
    }

    public function test_the_new_form_chains_again_and_the_save_closes_the_dialog(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 30, 'price' => 18_500]);
        $third = $this->serviceCreated(['name' => 'Sobrancelha Dusk '.Str::random(6), 'duration_minutes' => 15, 'price' => 6_000]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked, $third) {
            $this->openEditDialog($browser, $client)
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitUntil("document.getElementById('start_time').value === '09:00'");

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '30'")
                // The new form offers the button again: it saves this Appointment and opens the next form.
                ->assertPresent('//button[contains(., "+ Adicionar serviço")]')
                ->click('//button[contains(., "+ Adicionar serviço")]')
                // The next form: the same Client and date, starting when the second Appointment ends, with the Service blank again.
                ->waitUntil("document.getElementById('start_time').value === '09:30'")
                ->assertSeeIn('#client', $client)
                ->assertInputValue('#date', Carbon::today()->toDateString())
                ->assertSee('Marcar serviço');
            $this->assertSame('', $browser->value('#duration_minutes'));

            $this->pickService($browser, $third->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '15'")
                // "Guardar" saves it and closes the dialog.
                ->press('Guardar')
                ->waitUntilMissing('[role="dialog"]');

            $stored = Appointment::query()->where('client_id', $appointment->client_id)->whereKeyNot($appointment->id)->orderBy('starts_at')->get();
            $stored->each(fn (Appointment $kept) => $this->appointmentKept($kept));

            $this->assertCount(2, $stored);
            $this->assertSame([$picked->id, $third->id], $stored->pluck('service_id')->all());
            $this->assertSame(['09:00', '09:30'], $stored->map(fn (Appointment $kept) => $kept->starts_at->format('H:i'))->all());
            $this->assertSame(['09:30', '09:45'], $stored->map(fn (Appointment $kept) => $kept->ends_at->format('H:i'))->all());
            $this->assertSame([AppointmentStatus::Confirmed->value], $stored->pluck('status')->unique()->all());
        });
    }

    public function test_a_chain_that_would_end_on_a_later_day_closes_the_dialog_and_opens_no_form(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 60, 'price' => 18_500]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked) {
            $this->openEditDialog($browser, $client)
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitUntil("document.getElementById('start_time').value === '09:00'");

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '60'")
                // Staff start it at 23:00, so an hour ends it at 24:00, on the next day. A save may end no later than that.
                ->type('#start_time', '1100PM')
                ->assertInputValue('#start_time', '23:00')
                ->click('//button[contains(., "+ Adicionar serviço")]')
                // It is saved, and the dialog closes with no form for another Appointment.
                ->waitUntilMissing('[role="dialog"]')
                ->assertDontSee('Marcar serviço');

            $second = $this->secondAppointment($appointment);
            $this->assertSame('23:00', $second->starts_at->format('H:i'));
            $this->assertSame('00:00', $second->ends_at->format('H:i'));
            $this->assertNotSame($second->starts_at->toDateString(), $second->ends_at->toDateString());
            $this->assertSame(2, Appointment::query()->where('client_id', $appointment->client_id)->count());
        });
    }

    public function test_a_booking_that_would_run_past_midnight_is_refused_and_nothing_is_stored(): void
    {
        $picked = $this->serviceCreated(['name' => 'Corte Dusk '.Str::random(6), 'duration_minutes' => 60, 'price' => 18_500]);
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);

        $this->browse(function (Browser $browser) use ($appointment, $client, $picked) {
            $this->openEditDialog($browser, $client)
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitUntil("document.getElementById('start_time').value === '09:00'");

            $this->pickService($browser, $picked->name);
            $browser->waitUntil("document.getElementById('duration_minutes').value === '60'")
                // Starting at 23:30, an hour would end at 00:30, past 24:00.
                ->type('#start_time', '1130PM')
                ->assertInputValue('#start_time', '23:30')
                ->press('Guardar')
                ->waitForText('A marcação tem de terminar até às 24:00.')
                // The dialog stays on the new form, and the edited Appointment is the only one stored.
                ->assertSee('Marcar serviço')
                ->assertPresent('[role="dialog"]');

            $this->assertSame(1, Appointment::query()->where('client_id', $appointment->client_id)->count());
        });
    }

    public function test_the_edit_dialog_stays_on_the_appointment_when_its_save_fails_validation(): void
    {
        [$appointment, $client] = $this->openedAppointment(AppointmentStatus::Confirmed);
        $price = $appointment->price;

        $this->browse(function (Browser $browser) use ($appointment, $client, $price) {
            $this->openEditDialog($browser, $client)
                // An Appointment cannot be saved without a price. Dusk's clear() empties the field without a keystroke, which React
                // does not see, so the form would still send the old price.
                ->keys('#price', ['{control}', 'a'], '{backspace}')
                ->assertInputValue('#price', '')
                ->click('//button[contains(., "+ Adicionar serviço")]')
                ->waitForText('O campo preço é obrigatório.')
                // Still the edit dialog of the same Appointment, with its status buttons and the Client in the title.
                ->assertSee('Estado: Confirmada')
                ->assertSee($client)
                ->assertPresent('[aria-label="Estado da marcação"]')
                // No new-Appointment form: no fixed Client field, no "Marcar serviço" title.
                ->assertMissing('#client')
                ->assertDontSee('Marcar serviço');

            // The change was not stored, and no second Appointment was.
            $this->assertSame($price, $appointment->refresh()->price);
            $this->assertSame(1, Appointment::query()->where('client_id', $appointment->client_id)->count());
        });
    }

    /**
     * One Appointment today for the signed-in Staff member, with its Client named so the test can find it on the grid.
     *
     * @return array{0: Appointment, 1: string}
     */
    private function openedAppointment(AppointmentStatus $status): array
    {
        $appointment = $this->appointmentOn(Carbon::today(), $status);
        $client = 'Cliente Dusk '.Str::random(6);
        $appointment->client->update(['name' => $client]);
        $appointment->update(['notes' => 'Nota original']);

        return [$appointment, $client];
    }

    /** Signs in and opens the edit dialog of the Appointment of the Client with this name. */
    private function openEditDialog(Browser $browser, string $client): Browser
    {
        return $browser->resize(1280, 800)
            ->visit('/login')
            ->type('#email', 'test@example.com')
            ->type('#password', 'password')
            ->press('button[type="submit"]')
            ->waitUntil("window.location.pathname !== '/login'", 15)
            ->visit('/appointments?view=day&date='.Carbon::today()->toDateString())
            ->click('//button[contains(., "'.$client.'")]')
            ->waitFor('#service')
            // The dialog animates in, and a click while it is still moving can miss.
            ->pause(300);
    }

    /** The Appointment "+ Adicionar serviço" stored for the same Client, which the test hands over to be removed afterwards. */
    private function secondAppointment(Appointment $first): Appointment
    {
        return $this->appointmentKept(Appointment::query()
            ->where('client_id', $first->client_id)
            ->whereKeyNot($first->id)
            ->sole());
    }
}
