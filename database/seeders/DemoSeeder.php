<?php

namespace Database\Seeders;

use App\Models\Client;
use Illuminate\Database\Seeder;

/**
 * Fills the store with one month of demo data, on request only
 * (`php artisan db:seed --class=DemoSeeder`). It runs in local and testing,
 * and does nothing when any Client already exists. Every module's dates fall
 * in that month except the Obligations, which sit on business days around the
 * run day (see ObligationsDemoSeeder).
 */
class DemoSeeder extends Seeder
{
    private const FAKER_LOCALE = 'pt_PT';

    /** Fixed so every run gives the same names. */
    private const FAKER_SEED = 2026;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if (Client::withTrashed()->exists()) {
            return;
        }

        $this->call(TestingLoginSeeder::class);

        $default = config('app.faker_locale');
        config(['app.faker_locale' => self::FAKER_LOCALE]);

        try {
            fake()->seed(self::FAKER_SEED);

            $this->call(ClientsDemoSeeder::class);
            $this->call(ClientFilesDemoSeeder::class);
            $this->call(ProductsDemoSeeder::class);
            $this->call(SuppliersDemoSeeder::class);
            $this->call(ServicesDemoSeeder::class);
            $this->call(PurchasesDemoSeeder::class);
            $this->call(AppointmentsDemoSeeder::class);
            $this->call(PaymentsDemoSeeder::class);
            $this->call(ExpensesDemoSeeder::class);
            $this->call(ObligationsDemoSeeder::class);
        } finally {
            config(['app.faker_locale' => $default]);
        }
    }
}
