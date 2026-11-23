<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientFile>
 */
class ClientFileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'original_name' => fake()->word().'.pdf',
            'storage_path' => 'client-files/'.fake()->uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
            'uploaded_by' => User::factory(),
        ];
    }
}
