<?php

namespace Database\Seeders;

use App\Models\Client;
use Illuminate\Database\Seeder;

/**
 * Thirty Clients with European Portuguese names. Called by DemoSeeder, which
 * guards the environment and sets the name generator.
 */
class ClientsDemoSeeder extends Seeder
{
    private const COUNT = 30;

    public function run(): void
    {
        Client::factory()->count(self::COUNT)->create();
    }
}
