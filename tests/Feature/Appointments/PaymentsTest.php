<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Appointment $appointment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        // Price 30,00 €.
        $this->appointment = Appointment::factory()->create(['user_id' => $this->user->id]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function pay(array $overrides = [], ?Appointment $appointment = null, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->user)->post('/appointments/'.($appointment ?? $this->appointment)->id.'/payments', array_merge([
            'amount' => '10,00',
            'method' => 'cash',
            'received_on' => '2026-11-23',
        ], $overrides));
    }

    /** @return array<string, mixed> */
    private function item(): array
    {
        $item = [];

        $this->actingAs($this->user)
            ->get('/appointments?view=day&date=2026-11-23')->assertOk()
            ->assertInertia(function (Assert $page) use (&$item): void {
                $item = $page->toArray()['props']['appointments'][0];
            });

        return $item;
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->post('/appointments/'.$this->appointment->id.'/payments', [])->assertRedirect('/login');
    }

    public function test_it_records_a_payment_with_who_recorded_it(): void
    {
        $this->pay(['amount' => '12,50', 'method' => 'card', 'received_on' => '2026-11-22'])->assertSessionHasNoErrors();

        $payment = Payment::query()->sole();
        $this->assertSame($this->appointment->id, $payment->appointment_id);
        $this->assertSame(12_500, $payment->amount);
        $this->assertSame('card', $payment->method);
        $this->assertSame('2026-11-22', $payment->received_on->toDateString());
        $this->assertSame($this->user->id, $payment->recorded_by);
    }

    public function test_partial_and_split_payments_reduce_the_outstanding_balance(): void
    {
        $this->pay(['amount' => '10', 'method' => 'cash']);
        $this->pay(['amount' => '5,5', 'method' => 'bank_transfer']);

        $this->assertSame(14_500, $this->appointment->outstandingBalance());

        $item = $this->item();
        $this->assertCount(2, $item['payments']);
        $this->assertSame('14,50', $item['outstanding']);
        $this->assertFalse($item['is_paid']);
    }

    public function test_an_appointment_with_no_balance_left_is_paid(): void
    {
        $this->pay(['amount' => '10']);
        $this->pay(['amount' => '20', 'method' => 'card']);

        $this->assertSame(0, $this->appointment->outstandingBalance());
        $item = $this->item();
        $this->assertTrue($item['is_paid']);
        $this->assertSame('0,00', $item['outstanding']);
    }

    public function test_an_unpaid_appointment_owes_its_full_price(): void
    {
        $item = $this->item();

        $this->assertSame([], $item['payments']);
        $this->assertSame('30,00', $item['outstanding']);
        $this->assertFalse($item['is_paid']);
    }

    public function test_it_cannot_take_more_than_the_outstanding_balance(): void
    {
        $this->pay(['amount' => '25']);
        $this->pay(['amount' => '5,01'])->assertSessionHasErrors('amount');

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_it_validates_the_payment(): void
    {
        $this->pay(['amount' => '0'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => 'abc'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => ''])->assertSessionHasErrors('amount');
        $this->pay(['method' => 'cheque'])->assertSessionHasErrors('method');
        $this->pay(['received_on' => '2999-01-01'])->assertSessionHasErrors('received_on');
        $this->pay(['received_on' => 'yesterday'])->assertSessionHasErrors('received_on');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_removing_a_payment_restores_the_balance(): void
    {
        $this->pay(['amount' => '30']);
        $payment = Payment::query()->sole();

        $this->actingAs($this->user)
            ->delete('/appointments/'.$this->appointment->id.'/payments/'.$payment->id)
            ->assertSessionHasNoErrors();

        $this->assertSame(30_000, $this->appointment->outstandingBalance());
        $this->assertFalse($this->item()['is_paid']);
    }

    public function test_another_staff_member_cannot_record_or_remove_payments(): void
    {
        $other = User::factory()->create();
        $payment = Payment::factory()->create(['appointment_id' => $this->appointment->id]);

        $this->pay([], null, $other)->assertNotFound();
        $this->actingAs($other)
            ->delete('/appointments/'.$this->appointment->id.'/payments/'.$payment->id)
            ->assertNotFound();

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_payment_of_another_appointment_cannot_be_removed_through_this_one(): void
    {
        $elsewhere = Payment::factory()->create();

        $this->actingAs($this->user)
            ->delete('/appointments/'.$this->appointment->id.'/payments/'.$elsewhere->id)
            ->assertNotFound();

        $this->assertSame(1, Payment::query()->count());
    }
}
