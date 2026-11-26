<?php

namespace Tests\Feature\Payments;

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PaymentsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_a_payment_up_to_the_outstanding_balance(): void
    {
        $user = User::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $user->id]);
        $service = new PaymentsService;

        $payment = $service->record($appointment, $user, $appointment->price, 'cash', '2026-11-23');

        $this->assertSame($appointment->price, $payment->amount);
        $this->assertSame($user->id, $payment->recorded_by);
        $this->assertSame(0, $appointment->refresh()->outstandingBalance());
    }

    public function test_never_exceeds_the_outstanding_balance(): void
    {
        $user = User::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $user->id]);

        $this->expectException(ValidationException::class);

        (new PaymentsService)->record($appointment, $user, $appointment->price + 1, 'cash', '2026-11-23');
    }

    public function test_only_the_booker_can_record_or_remove(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $user->id]);
        $payment = (new PaymentsService)->record($appointment, $user, 1000, 'cash', '2026-11-23');

        try {
            (new PaymentsService)->record($appointment, $other, 1000, 'cash', '2026-11-23');
            $this->fail('A different Staff member recorded a Payment.');
        } catch (AuthorizationException) {
        }

        try {
            (new PaymentsService)->remove($appointment, $payment, $other);
            $this->fail('A different Staff member removed a Payment.');
        } catch (AuthorizationException) {
        }

        $this->assertNull($payment->refresh()->deleted_at);
    }

    public function test_removes_a_payment_of_that_appointment_only(): void
    {
        $user = User::factory()->create();
        $appointment = Appointment::factory()->create(['user_id' => $user->id]);
        $elsewhere = Appointment::factory()->create(['user_id' => $user->id]);
        $payment = Payment::factory()->create(['appointment_id' => $elsewhere->id]);

        try {
            (new PaymentsService)->remove($appointment, $payment, $user);
            $this->fail('Removed a Payment of another Appointment.');
        } catch (NotFoundHttpException) {
        }

        (new PaymentsService)->remove($elsewhere, $payment, $user);

        $this->assertSoftDeleted($payment);
    }
}
