<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RootRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_the_root_to_the_login_page()
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_signed_in_users_are_redirected_from_the_root_to_the_dashboard()
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_the_root_route_keeps_its_name()
    {
        $this->assertSame('/', route('home', absolute: false));
    }
}
