<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\SignInThrottle;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_an_unknown_email_reads_like_a_bad_token(): void
    {
        $user = User::factory()->create();

        foreach ([$user->email, 'nobody@example.test'] as $email) {
            $this->post('/reset-password', [
                'token' => 'bad-token',
                'email' => $email,
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])->assertSessionHasErrors(['email' => __('passwords.token')]);
        }
    }

    public function test_both_reset_forms_are_rate_limited(): void
    {
        foreach (['/forgot-password', '/reset-password'] as $url) {
            for ($i = 0; $i < 6; $i++) {
                $this->post($url, []);
            }

            $this->post($url, [])->assertSessionHasErrors(['email' => __('auth.too_many_requests')]);
        }
    }

    public function test_resetting_the_password_unlocks_the_account_and_marks_the_browser_as_known(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1']);

        $this->post('/reset-password', [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertCookie(SignInThrottle::cookieName($user->id), '1');

        $this->post('/login', ['email' => $user->email, 'password' => 'new-password']);
        $this->assertAuthenticated();
    }
}
