<?php

namespace Tests\Browser;

/**
 * The rules for where the browser tests find the app and the browser. Kept
 * apart from DuskTestCase so they can be unit tested without a browser.
 */
final class BrowserEnvironment
{
    /**
     * Whether the browser runs in a Sail container, so no ChromeDriver is started
     * on the host. Sail sets LARAVEL_SAIL=1 in the shell, and PHP does not copy
     * shell variables into $_ENV by default, so both places are checked.
     */
    public static function runningInSail(): bool
    {
        return self::isOne(getenv('LARAVEL_SAIL')) || self::isOne($_ENV['LARAVEL_SAIL'] ?? null);
    }

    /**
     * The address the browser opens. A browser in a container cannot reach the
     * host's localhost, so DUSK_APP_URL, when set, replaces APP_URL.
     */
    public static function baseUrl(string $appUrl, string|false|null $override): string
    {
        $url = ($override === false || $override === null || $override === '') ? $appUrl : $override;

        return rtrim($url, '/');
    }

    private static function isOne(mixed $value): bool
    {
        return (string) $value === '1';
    }
}
