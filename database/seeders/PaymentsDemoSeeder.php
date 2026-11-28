<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Payments\PaymentsService;
use Illuminate\Database\Seeder;

/**
 * One Payment for each Completed Appointment, recorded through
 * PaymentsService on the Appointment's date. Most pay the full price; every
 * sixth pays half, so an Outstanding balance shows. Methods rotate through
 * cash, card and bank transfer. Needs the Appointments seeder. Called by
 * DemoSeeder.
 */
class PaymentsDemoSeeder extends Seeder
{
    private const METHODS = [PaymentMethod::Cash, PaymentMethod::Card, PaymentMethod::BankTransfer];

    private const PART_PAID_EVERY = 6;

    public function run(): void
    {
        $by = User::where('email', 'test@example.com')->firstOrFail();
        $payments = app(PaymentsService::class);

        foreach (Appointment::completed()->orderBy('starts_at')->orderBy('id')->get() as $i => $appointment) {
            $amount = $i % self::PART_PAID_EVERY === 3 ? intdiv($appointment->price, 2) : $appointment->price;

            if ($amount <= 0) {
                continue;
            }

            $payments->record(
                $appointment, $by, $amount,
                self::METHODS[$i % count(self::METHODS)]->value,
                $appointment->starts_at->toDateString(),
            );
        }
    }
}
