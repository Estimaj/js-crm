<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function loginEnvironments(): array
    {
        return ['testing' => ['testing'], 'local' => ['local']];
    }

    #[DataProvider('loginEnvironments')]
    public function test_it_seeds_the_testing_login(string $environment)
    {
        $this->app['env'] = $environment;

        (new DatabaseSeeder)->run();

        $user = User::where('email', 'test@example.com')->first();

        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    #[DataProvider('otherEnvironments')]
    public function test_it_seeds_no_users_elsewhere(string $environment)
    {
        $this->app['env'] = $environment;

        (new DatabaseSeeder)->run();

        $this->assertSame(0, User::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherEnvironments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging']];
    }

    public function test_seeding_twice_keeps_one_login()
    {
        (new DatabaseSeeder)->run();
        (new DatabaseSeeder)->run();

        $this->assertSame(1, User::count());
    }
}
