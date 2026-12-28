<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The hourly count of failed sign-ins for one account, and the browsers it does not apply to.
 *
 * Anyone who knows an email can fill that count, so a browser that has proved it is the owner's, by signing in or by
 * resetting the password, is let past it. The cookie cannot be made up: the framework encrypts it together with its
 * name. The per-minute limits still apply to that browser.
 */
class SignInThrottle
{
    private const COOKIE_MINUTES = 60 * 24 * 365;

    public static function accountKey(int|string $accountId): string
    {
        return 'login-account:'.$accountId;
    }

    public static function cookieName(int|string $accountId): string
    {
        return 'known_browser_'.$accountId;
    }

    public static function trustThisBrowser(Authenticatable $account): void
    {
        RateLimiter::clear(self::accountKey($account->getAuthIdentifier()));
        Cookie::queue(self::cookieName($account->getAuthIdentifier()), '1', self::COOKIE_MINUTES);
    }
}
