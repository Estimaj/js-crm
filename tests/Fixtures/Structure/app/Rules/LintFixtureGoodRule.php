<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class LintFixtureGoodRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void {}
}
