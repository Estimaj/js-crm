<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\SignInThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_wrong_credentials_are_reported_in_portuguese()
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors([
            'email' => 'Estas credenciais não correspondem aos nossos registos.',
        ]);
    }

    public function test_missing_login_fields_are_reported_in_portuguese()
    {
        $this->post('/login', [
            'email' => '',
            'password' => '',
        ])->assertSessionHasErrors([
            'email' => 'O campo email é obrigatório.',
            'password' => 'O campo palavra-passe é obrigatório.',
        ]);
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_one_ip_cannot_try_many_accounts(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => "guess{$i}@example.test", 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_many_ips_cannot_keep_guessing_one_account(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->minutes();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticated();
    }

    public function test_signing_in_marks_the_browser_as_known(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertCookie(SignInThrottle::cookieName($user->id), '1');
    }

    public function test_a_known_browser_is_not_locked_out_by_guesses_from_elsewhere(): void
    {
        $user = User::factory()->create();
        $this->guessFromManyAddresses($user->email);

        $this->withCookie(SignInThrottle::cookieName($user->id), '1')
            ->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
    }

    public function test_a_made_up_cookie_does_not_mark_a_browser_as_known(): void
    {
        $user = User::factory()->create();
        $this->guessFromManyAddresses($user->email);

        $this->withUnencryptedCookie(SignInThrottle::cookieName($user->id), '1')
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_known_browser_still_has_five_tries_a_minute(): void
    {
        $user = User::factory()->create();
        $this->withCookie(SignInThrottle::cookieName($user->id), '1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function guessFromManyAddresses(string $email): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post('/login', ['email' => $email, 'password' => 'wrong-password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1']);
    }
}
