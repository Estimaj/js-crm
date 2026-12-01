<?php

namespace Tests\Feature\Review;

use App\Models\Client;
use App\Models\User;
use Tests\TestCase;

/**
 * Apart from ReviewCommandsTest: the reset rebuilds the schema, which SQLite
 * cannot do inside the transaction RefreshDatabase wraps a test in.
 */
class ReviewResetCommandTest extends TestCase
{
    public function test_reset_returns_to_the_empty_state(): void
    {
        $this->artisan('migrate', ['--force' => true]);
        Client::factory()->create();

        $this->artisan('review:reset', ['state' => 'empty'])->assertSuccessful();

        $this->assertSame(0, Client::withTrashed()->count());
        $this->assertSame(['test@example.com'], User::pluck('email')->all());
    }

    public function test_reset_returns_to_the_demo_state(): void
    {
        $this->artisan('review:reset', ['state' => 'demo'])->assertSuccessful();

        $this->assertGreaterThan(0, Client::count());
        $this->assertSame(['test@example.com'], User::pluck('email')->all());
    }

    public function test_reset_refuses_an_unknown_state_and_keeps_the_data(): void
    {
        $this->artisan('migrate', ['--force' => true]);
        Client::factory()->create();

        $this->artisan('review:reset', ['state' => 'full'])->assertFailed();

        $this->assertSame(1, Client::count());
    }

    public function test_reset_refuses_outside_local_and_testing_and_keeps_the_data(): void
    {
        $this->artisan('migrate', ['--force' => true]);
        Client::factory()->create();
        $this->app['env'] = 'production';

        $this->artisan('review:reset', ['state' => 'empty'])->expectsOutputToContain('Refused')->assertFailed();

        $this->app['env'] = 'testing';
        $this->assertSame(1, Client::count());
    }
}
