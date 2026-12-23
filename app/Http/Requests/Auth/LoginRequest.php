<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Failed attempts for one email from one IP, per minute. */
    private const MAX_PER_EMAIL_AND_IP = 5;

    /** Failed attempts from one IP, whatever the email, per minute. */
    private const MAX_PER_IP = 20;

    /** Failed attempts for one email, whatever the IP, per hour. */
    private const MAX_PER_EMAIL = 20;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            foreach ($this->limits() as $key => [, $decaySeconds]) {
                RateLimiter::hit($key, $decaySeconds);
            }

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // The IP's count stays: one good password must not reset the guesses made at other accounts.
        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->emailThrottleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $seconds = 0;

        foreach ($this->limits() as $key => [$maxAttempts]) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                $seconds = max($seconds, RateLimiter::availableIn($key));
            }
        }

        if ($seconds === 0) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return $this->normalisedEmail().'|'.$this->ip();
    }

    private function emailThrottleKey(): string
    {
        return 'login-email:'.$this->normalisedEmail();
    }

    private function normalisedEmail(): string
    {
        return Str::transliterate(Str::lower($this->string('email')));
    }

    /**
     * Every counter a sign-in is checked against.
     *
     * @return array<string, array{int, int}> the key, then the most attempts and the seconds they are counted for
     */
    private function limits(): array
    {
        return [
            $this->throttleKey() => [self::MAX_PER_EMAIL_AND_IP, 60],
            'login-ip:'.$this->ip() => [self::MAX_PER_IP, 60],
            $this->emailThrottleKey() => [self::MAX_PER_EMAIL, 3600],
        ];
    }
}
