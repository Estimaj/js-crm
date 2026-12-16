<?php

namespace App\Rules;

use App\Support\Clock;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The end of a timed Time block: a time of day, or 24:00 (the midnight that
 * closes the block's day). Nothing later, since a timed block stays on one day.
 */
class TimedEnd implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{2}:[0-5]\d$/', $value) !== 1) {
            $fail('A hora de fim não é válida.');

            return;
        }

        if (Clock::minutes($value) > Clock::MINUTES_PER_DAY) {
            $fail('O fim não pode passar da meia-noite.');
        }
    }
}
