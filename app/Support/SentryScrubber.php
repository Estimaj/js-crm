<?php

namespace App\Support;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\Logs\Log;

/**
 * Keeps search text out of what the server sends to Sentry. config/sentry.php runs it on errors, traces,
 * breadcrumbs and logs. resources/js/lib/sentry-scrub.ts does the same for the browser.
 */
final class SentryScrubber
{
    /** The query parameters that hold typed text or an address: the search boxes (`search`, Reports' `q[topic]`) and `email`. */
    private const QUERY_PARAMETER = '/((?:^|[?&;])(?:search|email|q(?:\[|%5B)[^=&#\s"\']*)=)[^&#\s"\']*/i';

    /** The SQL at the end of a QueryException message, where Laravel writes the bound values in. */
    private const BOUND_SQL = '/(\(Connection: [^\n]*?, SQL: ).*\)/s';

    public static function event(Event $event): Event
    {
        $event->setRequest(self::values($event->getRequest()));
        $event->setExtra(self::values($event->getExtra()));

        foreach ($event->getContexts() as $name => $context) {
            $event->setContext($name, self::values($context));
        }

        if (($message = $event->getMessage()) !== null) {
            $formatted = $event->getMessageFormatted();

            $event->setMessage(
                self::text($message),
                self::values($event->getMessageParams()),
                $formatted === null ? null : self::text($formatted),
            );
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::text($exception->getValue()));
        }

        foreach ($event->getSpans() as $span) {
            if (($description = $span->getDescription()) !== null) {
                $span->setDescription(self::text($description));
            }

            $span->setData(self::values($span->getData()));
        }

        return $event;
    }

    public static function breadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        if (($message = $breadcrumb->getMessage()) !== null) {
            $breadcrumb = $breadcrumb->withMessage(self::text($message));
        }

        foreach (self::values($breadcrumb->getMetadata()) as $name => $value) {
            $breadcrumb = $breadcrumb->withMetadata((string) $name, $value);
        }

        return $breadcrumb;
    }

    public static function log(Log $log): Log
    {
        $log->setBody(self::text($log->getBody()));

        foreach ($log->attributes()->all() as $name => $attribute) {
            if (is_string($value = $attribute->getValue())) {
                $log->setAttribute($name, self::text($value));
            }
        }

        return $log;
    }

    public static function text(string $value): string
    {
        // A failed match gives null. Sending nothing of the string is safer than sending all of it.
        $value = preg_replace(self::BOUND_SQL, '$1[Filtered])', $value) ?? '[Filtered]';

        return preg_replace(self::QUERY_PARAMETER, '$1[Filtered]', $value) ?? '[Filtered]';
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function values(array $values): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            is_string($value) => self::text($value),
            is_array($value) => self::values($value),
            default => $value,
        }, $values);
    }
}
