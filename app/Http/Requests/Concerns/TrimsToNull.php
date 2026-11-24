<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Text cleaning for form requests: surrounding spaces are removed and a blank
 * value becomes null.
 *
 * @mixin FormRequest
 */
trait TrimsToNull
{
    /** The typed text without surrounding spaces, or null when it is blank. */
    public function nullableText(string $key): ?string
    {
        return self::trimToNull($this->input($key));
    }

    /**
     * Every string in the array trimmed, blank ones as null. Other values become null.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string|null>
     */
    protected function trimmedToNull(array $values): array
    {
        return array_map(fn ($value) => self::trimToNull($value), $values);
    }

    private static function trimToNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
