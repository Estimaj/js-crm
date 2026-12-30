<?php

namespace App\Support;

/**
 * The one rule for an Activity entry's input and output: mask secrets, trim every list to 50 entries with the total
 * noted, and cut the JSON at 64 KB without splitting a character.
 */
final class ActivityBody
{
    private const LIST_LIMIT = 50;

    private const BYTE_LIMIT = 65_536;

    private const MASK = '[Filtered]';

    /** A query parameter in an address: its separator, name and value. */
    private const PARAMETER = '/([?&])([^=&#\s"\']+)=([^&#\s"\']*)/';

    /**
     * @param  bool  $keepErrorMessages  in an answer, what sits under `errors` is keyed by field name but holds the
     *                                   messages shown, so a field called `password` there is not a password
     * @return array{json: string|null, trimmed: bool, truncated: bool}
     */
    public static function encode(mixed $body, bool $keepErrorMessages = false): array
    {
        if ($body === null) {
            return ['json' => null, 'trimmed' => false, 'truncated' => false];
        }

        $trimmed = false;
        $json = json_encode(
            self::clean($body, $trimmed, $keepErrorMessages, false),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $truncated = strlen($json) > self::BYTE_LIMIT;

        return [
            'json' => $truncated ? mb_strcut($json, 0, self::BYTE_LIMIT, 'UTF-8') : $json,
            'trimmed' => $trimmed,
            'truncated' => $truncated,
        ];
    }

    /** Masks the reset token and the secret query parameters in an address, or in text that holds one. */
    public static function address(string $value): string
    {
        // A failed match gives null. Keeping nothing of the string is safer than keeping all of it.
        $value = preg_replace(SentryScrubber::RESET_TOKEN, '$1'.self::MASK, $value) ?? self::MASK;

        return preg_replace_callback(self::PARAMETER, function (array $match): string {
            // `a[token]` and `a%5Btoken%5D` name a token too.
            $names = preg_split('/[\[\]]+/', rawurldecode($match[2]), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            return array_intersect($names, SentryScrubber::SECRET_FIELDS) === []
                ? $match[0]
                : $match[1].$match[2].'='.self::MASK;
        }, $value) ?? self::MASK;
    }

    private static function clean(mixed $value, bool &$trimmed, bool $keepErrorMessages, bool $inErrors): mixed
    {
        if (is_string($value)) {
            return self::address($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        // A list may have gaps in its numbering, such as a filtered collection.
        $total = count($value);
        $trim = $total > self::LIST_LIMIT && array_filter(array_keys($value), is_string(...)) === [];

        if ($trim) {
            $value = array_slice($value, 0, self::LIST_LIMIT);
            $trimmed = true;
        }

        foreach ($value as $name => $item) {
            $value[$name] = ! $inErrors && in_array($name, SentryScrubber::SECRET_FIELDS, true)
                ? self::MASK
                : self::clean($item, $trimmed, $keepErrorMessages, $inErrors || ($keepErrorMessages && $name === 'errors'));
        }

        if ($trim) {
            $value[] = sprintf('[trimmed: showing %d of %d]', self::LIST_LIMIT, $total);
        }

        return $value;
    }
}
