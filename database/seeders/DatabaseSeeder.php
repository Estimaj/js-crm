<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the testing login in local and testing only, so a local app
     * works after one seed command. Other environments get no users.
     * The password matches the user factory default.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->call(TestingLoginSeeder::class);
    }
}
